# AF structured configuration

AF-CONFIG-02 provides storage infrastructure for dynamic addon records. ATF and Advanced FastNews continue to use their current paths until their own migrations are installed. Small independent MyBB settings can stay in the settings API.

## Storage and lifecycle

An addon calls `AF_Config_Store::install($db, 'af_example_layouts')` from its existing install and upgrade functions. Choose a dedicated AF table per independently managed entity type. The service uses the MyBB table prefix and driver, InnoDB with the configured collation on MySQL/MariaDB, and TEXT on PostgreSQL and SQLite. Opening a store performs no DDL. Core install and activation create `af_config_legacy_archive` idempotently. Core uninstall retains this archive.

Each record has a stable lowercase ID, schema version, opaque revision, modification time, current JSON and previous JSON with its version. Activity, ordering, and addon-specific parameters belong in the validated payload. Use a dedicated addon schema if those properties need SQL indexing or foreign keys. Keep separately authored objects in separate records. JSON payloads are limited to 256 KiB and 64 levels. MySQL uses MEDIUMTEXT to avoid the smaller TEXT limit.

## Example integration

```php
// Inside the addon's existing install and upgrade functions:
AF_Config_Store::install($db, 'af_example_layouts');

// At the composition boundary:
$layouts = new AF_Config_Store($db, 'af_example_layouts', 1,
    static function (array $input, int $version): array {
        $columns = $input['columns'] ?? null;
        $order = $input['order'] ?? null;
        $active = $input['active'] ?? null;
        if ($version !== 1 || !is_int($columns) || $columns < 1 || $columns > 4
            || !is_int($order) || $order < 0 || $order > 10000 || !is_bool($active)) {
            throw new InvalidArgumentException('Invalid layout.');
        }
        return ['columns'=>$columns, 'order'=>$order, 'active'=>$active];
    });

$layout = $layouts->read('home', ['columns'=>2, 'order'=>10, 'active'=>true]);

// In an authorized ACP POST handler, after CSRF and field validation:
$result = $layouts->update('home', $normalizedInput, $revisionFromForm);
```

The controller verifies ACP permission and MyBB CSRF before calling a mutation, maps status codes to administrator-facing messages, and escapes render output. The service accepts validated data. An addon validator selects supported fields, validates types and ranges, allowlists IDs and options, and converts old payload versions on read where compatible. It must be deterministic and idempotent. Reject unsupported versions and arbitrary file paths. Store verified media identifiers or paths from an addon-owned upload mechanism. Never interpret JSON values as code. To add a format version, increase the constructor version and update the validator before writing the new format. A later write stores the current version and preserves the previous payload.

## Read, write and diagnose

- `read(id, default, fresh: true)` forces a read on the database writer. The result identifies the source as `current`, `previous`, or `default`, and returns a reason, current row revision and version, and modification time. A valid previous payload is used when the current payload cannot be decoded or validated. Missing, intentionally deleted, or unusable records fall back to the caller's default. A fallback never writes to storage.
- `ids()` lists live IDs in one query and primes the request cache. Call `read()` for each ID so validation and fallback apply per record. At a public collection boundary, handle a list query failure with the component's safe default.
- `create(id, data)` requires a new ID. `update(id, data, revision)` and `delete(id, revision)` compare the form revision in the SQL predicate. Delete keeps a tombstone so old forms and legacy migration cannot silently resurrect the ID. Keep related fields that must change atomically in one record. The revision, payload, previous version and timestamp change together in one statement.
- `saved` requires direct read-back of the expected row after the write. `unchanged` means the fresh DB row already matches. `conflict` requires reloading the current configuration before applying edits. `invalid_current` blocks replacement of a damaged or unsupported record. `invalid_data`, `invalid_revision`, `database_error`, and `unconfirmed` are distinct failures. For `unconfirmed`, re-read before retrying or removing a newly uploaded resource. An operation may have committed before confirmation failed.
- Cache entries live only for the current PHP request and are scoped to the connection, table and record. A write evicts the affected entry and refreshes it from the writer. The next request reads the DB. No filesystem cache, global cache purge, settings rebuild or OPcache invalidation is involved.
- ACP diagnostics can show the object ID, source, reason, revision, version and timestamp. Driver failures expose a generic error. Keep JSON, SQL, credentials and operator input out of public errors and diagnostic logs.

## Legacy migration and rollback

1. Deploy code that can read the old configuration until cutover. Suspend writes to the legacy source while migrating. Run the owning addon's versioned migration with the destination schema ready and no enclosing SQL transaction.
2. Call `importLegacy('af_example_layout', $map)`. It reads the exact value from the writer, blocks ambiguous duplicate rows, records a byte-preserving backup in the AF archive, and confirms that backup before invoking the map. Decode JSON with `JSON_THROW_ON_ERROR` and reject damaged shapes. The map produces validated records keyed by their stable IDs. It may explicitly map an intentionally empty legacy value to no records.
3. The copy validates all mapped values first. It then creates and verifies the records in one transaction, preserving matching records on retry and rolling back on conflicts. It keeps the archive even when the copy fails. Re-run after an uncertain commit to confirm the destination. A different record with the same ID is a migration conflict.
4. Treat `copied` as confirmation of the mapped destination only. Before cutover, verify the complete migration and compare the current source digest with `source_sha256`. Switch the addon readers and writers, remove registration of the legacy setting, and retire the original settings row under its expected source digest or revision. The owning migration then rebuilds MyBB settings once. Cleanup is addon-specific because settings may have multiple readers or writers during rolling deployment. AF-CONFIG-02 copies and archives values only when invoked explicitly, and never retires a setting.
5. For rollback, stop writes, snapshot the new addon tables, and decide how to preserve post-cutover edits before restoring an older configuration. Retrieve the archive with `AF_Config_Store::legacyBackup($db, $archiveId)` in an authorized admin migration. Verify the returned setting name and SHA-256 after strict Base64 decoding. Restore the original row only after checking for conflicts, re-enable the legacy reader and writer together, then rebuild MyBB settings. Keep the archive and new tables for recovery.

## ATF library cutover (AF-CONFIG-03)

ATF schema migration 1 runs through the addon install, activate and upgrade callbacks. Stop concurrent writes from older ATF code during deployment. Confirm `ACP → Adaptive Theme Framework → Диагностика` reports a ready migration and the expected counts before reopening style administration.

- `af_atf_presets` and `af_atf_backgrounds` hold one record per stable ID. `af_atf_config` holds library policies, the stock background (with its effects and file references), and the cutover marker. A policy revision serializes each library's writes. The policy and changed records commit together on the writer connection.
- The two legacy JSON libraries, the pipe-delimited background collection, and the five legacy default and availability settings are backed up by exact value. The cutover marker records archive IDs and source hashes. Legacy rows are retired only after the confirmed cutover and an exact source comparison. A retry can finish retirement without reimporting or overwriting new edits. Missing or invalid storage falls back to existing safe rendering defaults. A damaged record never triggers an automatic write.
- Forum appearance still uses the existing `forums.af_atf_card_image` field keyed by `fid`. MyBB's forum cache already transports that data. Font Awesome assignments, user preferences, and independent settings for enabling the style editor and accent selection retain their existing storage. The legacy ATF header setting belongs to the separate FastNews migration.
- Only lifecycle retirement rebuilds MyBB's settings file. Preset and background writes use the request-scoped AF store cache. Diagnostics include migration state, counts, invalid record IDs and the last opt-in save report.
- Roll back using the archive IDs in the migration marker and the procedure above. Keep the new tables and uploaded files. A legacy setting that was already empty can only be archived as empty. The migration cannot reconstruct missing record metadata from a directory of files.

## FastNews header cutover (AF-CONFIG-04)

`af_fastnews_config` contains one draft, one published snapshot and the migration marker. Each snapshot holds a complete header aggregate, including composition, stable block and announcement IDs, order, links and approved image references. Keeping the aggregate together lets public rendering see one consistent layout. AF_Config_Store retains the previous published payload and its schema version in the publication row. The legacy FastNews content editor still uses its existing datacache. There is no second news table.

Both ACP header pages edit the same revision. **Save draft** persists changes for preview. **Publish draft** validates the saved snapshot and commits an update of both revisions in one transaction. The draft revision is advanced to reject a concurrent edit based on an older form. Public rendering reads the published snapshot, then its previous valid value, then the bundled header. Image uploads use ATF's existing upload and effect validation contract. Ordinary edits and publication do not rebuild MyBB settings.

The FastNews lifecycle migration archives both legacy values independently if present. The initial publication uses the FastNews setting if present, even when empty, and otherwise the legacy ATF setting. This matches the old reader's precedence. If values conflict, the migration marker records the selected source and the archive references for both. Files stay in place. An invalid selected snapshot blocks cutover. Once the published row and marker are confirmed, exact-match removal retires only the archived legacy settings and rebuilds MyBB settings once. Stop legacy writers during deployment. A retry after cutover completes cleanup without reimporting data. Use the shared archive rollback procedure above if required.

The [FastNews header composition contract](AFN_HEADER_COMPOSITION_CONTRACT.md) defines the panel model and its read-time normalization within these snapshots.
