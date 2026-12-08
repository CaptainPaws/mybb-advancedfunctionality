<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/runtime_paths.php';
require_once __DIR__.'/guard_storage.php';

final class AF_AGE_RuntimePlacement
{
    public static function record(AF_AGE_GuardStorage $storage, string $instance): ?array
    {
        $record = $storage->readPlacement();
        if ($record !== null && (($record['version'] ?? null) !== AF_AGE_RuntimePaths::VERSION
            || ($record['instance'] ?? null) !== $instance || !array_key_exists('journal', $record)
            || !is_array($record['results'] ?? null) || ($record['saved_path'] ?? null) !== null)) {
            throw new RuntimeException('PLACEMENT_STATE_INVALID');
        }
        return $record;
    }

    public static function discover(?string $instance): array
    {
        $placement = AF_AGE_RuntimePaths::discover($instance);
        if ($instance === null) {
            return $placement;
        }
        try {
            $record = self::record(new AF_AGE_GuardStorage(), $instance);
            if (!empty($record['prepared'])) {
                return AF_AGE_RuntimePaths::discover($instance, $record['prepared']);
            }
            if (($record['requested_profile'] ?? null) === AF_AGE_RuntimePaths::EMBEDDED_RUNTIME
                && $placement['effective'] !== null && empty($placement['effective']['exists'])) {
                $placement['effective'] = $placement['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME];
            }
            return $placement;
        } catch (Throwable) {
            $placement['effective'] = null;
            $placement['status'] = 'BLOCKED';
            $placement['reason'] = 'PLACEMENT_STATE_INVALID';
            return $placement;
        }
    }

    public static function chooseEmbedded(string $instance, string $fingerprint): void
    {
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function (?array $guard) use ($storage, $instance, $fingerprint): array {
            if (($storage->installationPending() || $storage->managementPending())) {
                throw new RuntimeException('INSTALL_BUSY');
            }
            $record = self::record($storage, $instance) ?? [
                'version' => AF_AGE_RuntimePaths::VERSION, 'instance' => $instance,
                'saved_path' => null, 'journal' => null, 'results' => [],
            ];
            $placement = AF_AGE_RuntimePaths::discover($instance);
            $embedded = $placement['candidates'][AF_AGE_RuntimePaths::EMBEDDED_RUNTIME];
            if (($guard['cleanup'] ?? null) === 'PENDING' || !empty($record['journal']) || !empty($record['protection_journal'])
                || !empty($record['prepared']) || $placement['effective'] === null
                || !empty($placement['effective']['exists']) || empty($embedded['available'])
                || !hash_equals($embedded['fingerprint'], $fingerprint)) {
                throw new RuntimeException('STATE_CHANGED');
            }
            $storage->initialize();
            $record['requested_profile'] = AF_AGE_RuntimePaths::EMBEDDED_RUNTIME;
            $storage->savePlacement($record);
            return $record;
        });
    }

    public static function probe(string $instance, string $profile, string $fingerprint, string $action, ?AF_AGE_MaintenanceActor $system = null): void
    {
        if ($system !== null && $action !== 'probe') {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function (?array $guard) use ($instance, $profile, $fingerprint, $action, $storage, $system): array {
            if (($guard['cleanup'] ?? null) === 'PENDING' || !empty($guard['objects'])) {
                throw new RuntimeException('PLACEMENT_GUARD_BUSY');
            }
            $record = self::record($storage, $instance) ?? [
                'version' => AF_AGE_RuntimePaths::VERSION, 'instance' => $instance,
                'saved_path' => null, 'journal' => null, 'results' => [],
            ];
            if (($record['protection_journal'] ?? null) !== null) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
            $binding = $record['prepared'] ?? null;
            $placement = AF_AGE_RuntimePaths::discover($instance, $binding);
            if ($action === 'recover') {
                if ($record['journal'] === null || !self::cleanup($record, $placement, $storage, false)) {
                    throw new RuntimeException('PLACEMENT_CLEANUP_REQUIRED');
                }
                return $record;
            }
            if ($action !== 'probe' || $record['journal'] !== null) {
                throw new RuntimeException('PLACEMENT_CLEANUP_REQUIRED');
            }
            $candidate = $placement['candidates'][$profile] ?? [];
            if ($system !== null && (!$system->permits($instance)
                || $profile !== AF_AGE_RuntimePaths::PRIVATE_RUNTIME
                || ($placement['effective']['profile'] ?? null) !== $profile
                || !AF_AGE_RuntimeProtection::privateEvidenceCurrent($record, $candidate)
                || !empty($record['private_exposure']))) {
                throw new RuntimeException('OWNER_UNVERIFIED');
            }
            $previous = $system !== null ? ($record['results'][$profile] ?? []) : [];

            if (empty($candidate['available']) || !hash_equals($candidate['fingerprint'], $fingerprint)
                || ($placement['effective']['exists'] ?? false) && $placement['effective']['profile'] !== $profile
                || $placement['effective'] === null) {
                throw new RuntimeException('PLACEMENT_CHANGED');
            }
            if ($system === null) {
                $storage->initialize();
            }
            $token = bin2hex(random_bytes(16));
            $directory = $candidate['parent'];
            $record['journal'] = ['profile' => $profile, 'fingerprint' => $fingerprint,
                'directory' => $directory, 'token' => $token, 'object' => null,
                'source' => $system !== null ? 'mybb_task' : 'acp'];
            $record['recommendation'] = $placement['recommended']['path'] ?? null;
            unset($record['results'][$profile]);
            $storage->savePlacement($record);
            $verified = false;
            try {
                $verified = self::write($record, $storage, $candidate, $instance);
            } finally {
                if (!self::cleanup($record, AF_AGE_RuntimePaths::discover($instance, $binding), $storage, $verified, $previous)) {
                    throw new RuntimeException('PLACEMENT_CLEANUP_REQUIRED');
                }
            }
            return $record;
        });
    }

    private static function write(array &$record, AF_AGE_GuardStorage $storage, array $candidate, string $instance): bool
    {
        $journal = $record['journal'];
        $current = AF_AGE_RuntimePaths::discover($instance, $record['prepared'] ?? null)['candidates'][$journal['profile']];
        if (($current['fingerprint'] ?? null) !== $journal['fingerprint']) {
            return false;
        }
        $file = @fopen(self::path($journal), 'x+b');
        if ($file === false) {
            return false;
        }
        try {
            $stat = fstat($file);
            if (!$stat || ($stat['mode'] & 0170133) !== 0100000 || $stat['nlink'] !== 1
                || $candidate['owner']['uid'] !== $stat['uid'] || $candidate['owner']['gid'] !== $stat['gid']) {
                return false;
            }
            $record['journal']['object'] = AF_AGE_RuntimePaths::identity($stat);
            $storage->savePlacement($record);
            $bytes = 'AFE-PLACEMENT-'.$journal['token']."\n";
            return fwrite($file, $bytes) === strlen($bytes) && fflush($file) && rewind($file)
                && fread($file, 128) === $bytes;
        } finally {
            fclose($file);
        }
    }

    private static function path(array $journal): string
    {
        if (!is_string($journal['token'] ?? null) || !preg_match('/\A[0-9a-f]{32}\z/D', $journal['token'])) {
            throw new RuntimeException('PLACEMENT_STATE_INVALID');
        }
        return $journal['directory'].'/.afe-placement-'.$journal['token'];
    }

    private static function cleanup(array &$record, array $placement, AF_AGE_GuardStorage $storage, bool $verified, array $previous = []): bool
    {
        $journal = $record['journal'];
        $profile = $journal['profile'];
        $current = $placement['candidates'][$profile] ?? [];
        if (!isset($current['fingerprint']) || $current['fingerprint'] !== $journal['fingerprint']
            || $current['parent'] !== $journal['directory']) {
            return false;
        }
        $path = self::path($journal);
        $stat = AF_AGE_RuntimePaths::stat($path);
        if ($stat) {
            if ($stat['nlink'] !== 1 || AF_AGE_RuntimePaths::identity($stat) !== $journal['object']
                || !@unlink($path) || AF_AGE_RuntimePaths::stat($path)) {
                return false;
            }
        } elseif (!AF_AGE_RuntimePaths::missing($journal['directory'], basename($path))) {
            return false;
        }
        $record['results'][$profile] = [
            'profile' => $profile, 'candidate_path' => $current['path'], 'canonical' => $current['canonical'],
            'owner' => $current['owner'], 'fingerprint' => $current['fingerprint'],
            'status' => $verified ? 'PASS' : 'BLOCKED', 'checked' => time(),
            'source' => $journal['source'] ?? 'acp',
        ];
        if (!$verified && AF_AGE_RuntimeProtection::probeValid($previous, $current)) {
            $record['results'][$profile] = $previous;
        }
        $record['journal'] = null;
        $storage->savePlacement($record);
        return true;
    }
}
