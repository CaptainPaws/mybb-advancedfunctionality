<?php

if (!defined('IN_MYBB')) {
    exit;
}

require_once __DIR__.'/runtime_placement.php';
require_once __DIR__.'/security_evidence.php';
require_once __DIR__.'/admission_policy.php';

final class AF_AGE_RuntimeProtection
{
    public const VERSION = 2;
    public const EVIDENCE_TTL = 30 * 86400;
    public const TTL = 86400;
    public const SCOPES = ['vhosts', 'aliases', 'links', 'proxy', 'other'];
    private const RULE = "Require all denied\n";

    public static function change(string $instance, int $actor, array $input): void
    {
        if ($actor <= 0) {
            throw new RuntimeException('OWNER_UNVERIFIED');
        }
        $storage = new AF_AGE_GuardStorage();
        $storage->locked(static function (?array $guard) use ($storage, $instance, $actor, $input): array {
            if (($guard['cleanup'] ?? null) === 'PENDING' || !empty($guard['objects'])) {
                throw new RuntimeException('PLACEMENT_GUARD_BUSY');
            }
            $record = AF_AGE_RuntimePlacement::record($storage, $instance);
            if ($record === null || ($record['journal'] ?? null) !== null) {
                throw new RuntimeException('PROTECTION_WRITE_FIRST');
            }
            if (($input['revision'] ?? '') !== ($record['protection_revision'] ?? 'new')) {
                throw new RuntimeException('STATE_CHANGED');
            }
            $record['protection_revision'] = bin2hex(random_bytes(16));
            $binding = $record['prepared'] ?? null;
            $placement = AF_AGE_RuntimePaths::discover($instance, $binding);
            $action = $input['action'];
            if (in_array($action, ['prepare', 'release', 'recover'], true) && ($storage->installationPending() || $storage->managementPending())) {
                throw new RuntimeException('INSTALL_BUSY');
            }
            if (($record['protection_journal'] ?? null) !== null) {
                if ($action !== 'recover') {
                    throw new RuntimeException('PROTECTION_CLEANUP');
                }
                self::recover($record, $placement, $storage);
                return $record;
            }
            if ($action === 'prepare') {
                self::prepare($record, $placement, $storage, $input);
                return $record;
            }
            if (empty($placement['effective']['prepared'])
                || !hash_equals($placement['effective']['fingerprint'], $input['fingerprint'])) {
                throw new RuntimeException('PROTECTION_BINDING_CHANGED');
            }
            $candidate = $placement['effective'];
            if ($action === 'private_evidence' && $candidate['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME) {
                self::privateEvidence($record, $candidate, $input, $actor);
            } elseif ($action === 'apache_rule' && $candidate['profile'] === AF_AGE_RuntimePaths::EMBEDDED_RUNTIME) {
                if (AF_AGE_SecurityGuard::status($instance)['status'] === 'VERIFIED') {
                    throw new RuntimeException('PROTECTION_ALREADY_VERIFIED');
                }
                self::apacheRule($record, $candidate, $storage, $input, $actor);
            } elseif (in_array($action, ['revoke', 'exposure'], true)) {
                AF_AGE_AdmissionPolicy::recordChange($record, $action, $record['protection']['source'] ?? null);
                unset($record['protection']);
                $record['private_exposure'] = $action === 'exposure' || !empty($record['private_exposure']);
                // Prior embedded observations depend on this token.
                $record['prepared']['generation'] = bin2hex(random_bytes(16));
            } elseif ($action === 'release') {
                self::release($record, $candidate, $storage, ($input['fallback'] ?? false) === true);
            } else {
                throw new RuntimeException('STATE_CHANGED');
            }
            $storage->savePlacement($record);
            return $record;
        });
    }

    private static function prepare(array &$record, array $placement, AF_AGE_GuardStorage $storage, array $input): void
    {
        $profile = $input['profile'];
        $candidate = $placement['candidates'][$profile] ?? [];
        $probe = $record['results'][$profile] ?? [];
        if (isset($record['prepared']) || empty($candidate['available']) || $candidate['presence'] !== 'MISSING'
            || $placement['effective'] === null || array_filter($placement['candidates'], static fn ($item) => $item['exists'])
            || !hash_equals($candidate['fingerprint'], $input['fingerprint'])
            || !self::probeValid($probe, $candidate)) {
            throw new RuntimeException('PROTECTION_WRITE_FIRST');
        }
        $path = $candidate['path'];
        $record['protection_journal'] = ['type' => 'directory', 'profile' => $profile, 'path' => $path, 'identity' => null,
            'root' => $placement['context']['root'], 'parent' => $candidate['parent_identity']];
        $storage->savePlacement($record);
        $parent = AF_AGE_RuntimePaths::stat(dirname($path));
        if (!$parent || AF_AGE_RuntimePaths::identity($parent) !== $candidate['parent_identity'] || !@mkdir($path, 0700)) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        $stat = AF_AGE_RuntimePaths::stat($path);
        if (!$stat || @realpath($path) !== $path || ($stat['mode'] & 0177777) !== 0040700
            || $stat['uid'] !== $candidate['owner']['uid'] || $stat['gid'] !== $candidate['owner']['gid']) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        $record['protection_journal']['identity'] = AF_AGE_RuntimePaths::identity($stat);
        $storage->savePlacement($record);
        $record['prepared'] = [
            'profile' => $profile, 'path' => $path, 'instance' => $record['instance'], 'root' => $placement['context']['root'],
            'identity' => AF_AGE_RuntimePaths::identity($stat), 'generation' => bin2hex(random_bytes(16)),
            'write_checked' => $probe['checked'],
        ];
        $record['protection_journal'] = null;
        unset($record['protection']);
        $storage->savePlacement($record);
    }

    public static function probeValid(array $probe, array $candidate): bool
    {
        return ($probe['status'] ?? null) === 'PASS' && ($probe['fingerprint'] ?? null) === ($candidate['fingerprint'] ?? null)
            && is_int($probe['checked'] ?? null) && $probe['checked'] <= time() && time() < $probe['checked'] + self::TTL;
    }

    private static function reference(array $input): string
    {
        if (!in_array($input['source'], ['configuration', 'hoster'], true)
            || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._#-]{0,79}\z/D', $input['reference'])) {
            throw new RuntimeException('EVIDENCE_INCOMPLETE');
        }
        return $input['reference'];
    }

    private static function privateEvidence(array &$record, array $candidate, array $input, int $actor): void
    {
        $persistent = ($input['source'] ?? null) === AF_AGE_AdmissionPolicy::PERSISTENT_SOURCE;
        $reference = $persistent ? null : self::reference($input);
        if (($persistent && ($input['operator'] ?? null) !== 'confirmed')
            || !in_array($input['layers'] ?? null, AF_AGE_AdmissionPolicy::LAYERS, true)
            || ($input['change_control'] ?? null) !== 'confirmed'
            || (!empty($record['private_exposure']) && ($input['remediated'] ?? null) !== 'confirmed')) {
            throw new RuntimeException('ADMISSION_CONFIGURATION_INCOMPLETE');
        }
        if (($candidate['outside_document_root'] ?? null) !== true
            || !self::probeValid($record['results'][$candidate['profile']] ?? [], $candidate)
            || array_diff(self::SCOPES, array_keys(array_filter($input['scope'], static fn ($value) => $value === 'absent')))) {
            throw new RuntimeException('PROTECTION_PRIVATE_EVIDENCE');
        }
        $worker = $input['worker'];
        $isolation = 'NOT_VERIFIED';
        if ($worker !== '') {
            if (!preg_match('/\A[1-9][0-9]{0,9}\z/D', $worker) || (int)$worker > 4294967294
                || $input['separation'] !== 'confirmed') {
                throw new RuntimeException('PROTECTION_ISOLATION');
            }
            $isolation = (int)$worker === $candidate['owner']['uid'] ? 'SAME_UID' : 'SEPARATION_ATTESTED';
        }
        $now = time();
        AF_AGE_AdmissionPolicy::recordChange($record, 'accepted', $input['source']);
        unset($record['private_exposure'], $record['persistent_invalidated']);
        $record['protection'] = ['version' => self::VERSION, 'actor' => $actor, 'source' => $input['source'],
            'reference' => $reference, 'scope' => self::SCOPES, 'layers' => $input['layers'], 'change_control' => 'confirmed',
            'policy_version' => AF_AGE_AdmissionPolicy::VERSION, 'isolation' => $isolation, 'worker' => $worker,
            'mechanisms' => ['directory_mode', 'unmapped_scope'], 'verified' => $now,
            'expires' => $persistent ? null : $now + self::EVIDENCE_TTL,
            'fingerprint' => self::fingerprint($record, $candidate)];
        if ($persistent) {
            $record['protection']['record_id'] = 'AGE-'.gmdate('Ymd', $now).'-'.bin2hex(random_bytes(16));
            $record['protection']['persistent_version'] = AF_AGE_AdmissionPolicy::PERSISTENT_VERSION;
            $record['protection']['operator'] = 'confirmed';
            $record['protection']['instance'] = $record['instance'];
            $record['protection']['profile'] = $candidate['profile'];
            $record['protection']['path'] = $candidate['path'];
        }
    }

    private static function fingerprint(array $record, array $candidate): string
    {
        return hash('sha256', serialize([self::VERSION, $record['prepared'], $candidate['fingerprint']]));
    }

    public static function privateStatus(array $record, array $candidate): array
    {
        if (!empty($record['private_exposure'])) {
            return ['status' => 'BLOCKED', 'reason' => 'HTTP_EXPOSURE', 'record' => null];
        }
        $proof = $record['protection'] ?? null;
        if (empty($candidate['prepared']) || $proof === null) {
            return ['status' => 'NOT_VERIFIED', 'reason' => 'PROTECTION_PRIVATE_EVIDENCE', 'record' => null];
        }
        if (!self::privateEvidenceCurrent($record, $candidate)) {
            return ['status' => 'STALE', 'reason' => self::isPersistent($proof)
                ? 'PERSISTENT_BOUNDARY_CHANGED' : 'WORKFLOW_EVIDENCE_EXPIRED', 'record' => null];
        }
        $local = self::probeValid($record['results'][$candidate['profile']] ?? [], $candidate);
        return ['status' => $local ? 'VERIFIED' : 'STALE', 'reason' => $local ? 'HTTP_VERIFIED' : 'WORKFLOW_LOCAL_EXPIRED',
            'record' => null];
    }

    public static function refreshPrivateEvidence(array $record, array $candidate, AF_AGE_GuardStorage $storage): void
    {
        if (empty($candidate['prepared']) || !empty($record['private_exposure'])
            || !empty($record['journal']) || !empty($record['protection_journal'])
            || ($candidate['outside_document_root'] ?? null) !== true) {
            return;
        }
        $previous = $record['protection'] ?? [];
        $current = self::privateEvidenceCurrent($record, $candidate);
        if (self::isPersistent($previous) || ($current && in_array($previous['source'], ['configuration', 'hoster'], true))) {
            return;
        }

        $claim = AF_AGE_SecurityEvidence::localBoundary($record, $candidate);
        if ($claim['status'] !== 'PASS' || ($current && $previous['source'] === 'signed_hosting')) {
            $claim = AF_AGE_SecurityEvidence::hosting($record, $candidate);
        }
        if ($claim['status'] !== 'PASS' || (($previous['source'] ?? null) === $claim['source']
            && $claim['issued'] <= ($previous['verified'] ?? 0))) {
            return;
        }

        $record['protection_revision'] = bin2hex(random_bytes(16));
        AF_AGE_AdmissionPolicy::recordChange($record, 'accepted', $claim['source']);
        $record['protection'] = ['version' => self::VERSION, 'source' => $claim['source'], 'scope' => self::SCOPES,
            'policy_version' => AF_AGE_AdmissionPolicy::VERSION, 'reference' => $claim['reference'], 'isolation' => 'NOT_VERIFIED',
            'mechanisms' => ['directory_mode', 'unmapped_scope'], 'verified' => $claim['issued'], 'expires' => $claim['expires'],
            'fingerprint' => self::fingerprint($record, $candidate)]
            + array_intersect_key($claim, array_flip(['digest', 'layers', 'issuer']));
        $storage->savePlacement($record);
    }

    public static function privateEvidenceCurrent(array $record, array $candidate): bool
    {
        $proof = $record['protection'] ?? [];
        if (!empty($record['private_exposure']) || empty($candidate['prepared']) || ($candidate['outside_document_root'] ?? null) !== true
            || ($proof['version'] ?? null) !== self::VERSION
            || ($proof['policy_version'] ?? AF_AGE_AdmissionPolicy::VERSION) !== AF_AGE_AdmissionPolicy::VERSION
            || !is_int($proof['verified'] ?? null) || $proof['verified'] <= 0 || $proof['verified'] > time()
            || ($proof['scope'] ?? null) !== self::SCOPES
            || ($proof['fingerprint'] ?? null) !== self::fingerprint($record, $candidate)) {
            return false;
        }
        if (self::isPersistent($proof)) {
            return empty($record['persistent_invalidated'])
                && $candidate['profile'] === AF_AGE_RuntimePaths::PRIVATE_RUNTIME
                && ($proof['persistent_version'] ?? null) === AF_AGE_AdmissionPolicy::PERSISTENT_VERSION
                && ($proof['policy_version'] ?? null) === AF_AGE_AdmissionPolicy::VERSION
                && is_int($proof['actor'] ?? null) && $proof['actor'] > 0
                && array_key_exists('expires', $proof) && $proof['expires'] === null
                && ($proof['operator'] ?? null) === 'confirmed' && ($proof['change_control'] ?? null) === 'confirmed'
                && in_array($proof['layers'] ?? null, AF_AGE_AdmissionPolicy::LAYERS, true);
        }
        if (!is_int($proof['expires'] ?? null) || $proof['expires'] <= time()) {
            return false;
        }
        if (($proof['source'] ?? null) === 'local_boundary') {
            $claim = AF_AGE_SecurityEvidence::localBoundary($record, $candidate);
            return $claim['status'] === 'PASS' && ($proof['digest'] ?? null) === $claim['digest']
                && $proof['verified'] === $claim['issued'] && $proof['expires'] === $claim['expires'];
        }
        if (($proof['source'] ?? null) === 'signed_hosting') {
            $issuer = AF_AGE_SecurityEvidence::issuer();
            return $issuer !== null && $issuer === ($proof['issuer'] ?? null)
                && $proof['expires'] <= $proof['verified'] + self::EVIDENCE_TTL;
        }
        return in_array($proof['source'] ?? null, ['configuration', 'hoster'], true)
            && (!isset($proof['policy_version']) || (in_array($proof['layers'] ?? null, AF_AGE_AdmissionPolicy::LAYERS, true)
                && ($proof['change_control'] ?? null) === 'confirmed'))
            && $proof['expires'] === $proof['verified'] + self::EVIDENCE_TTL;
    }

    public static function isPersistent(array $proof): bool
    {
        return ($proof['source'] ?? null) === AF_AGE_AdmissionPolicy::PERSISTENT_SOURCE;
    }

    // Called only by an authorized ACP action or a maintenance actor under the Guard lock.
    public static function observePersistentBoundary(array $state, AF_AGE_GuardStorage $storage): bool
    {
        $record = $state['record'] ?? [];
        $proof = $record['protection'] ?? [];
        if (!self::isPersistent($proof) || !empty($record['persistent_invalidated']) || !empty($record['private_exposure'])
            || !empty($record['journal']) || !empty($record['protection_journal'])
            || empty($state['placement']['context']['root'])) {
            return false;
        }
        $candidate = $state['candidate'];
        if (self::privateEvidenceCurrent($record, $candidate)) {
            return false;
        }
        $record['persistent_invalidated'] = time();
        $record['protection_revision'] = bin2hex(random_bytes(16));
        AF_AGE_AdmissionPolicy::recordChange($record, 'context_changed', $proof['source']);
        $storage->savePlacement($record);
        return true;
    }

    private static function apacheRule(array &$record, array $candidate, AF_AGE_GuardStorage $storage, array $input, int $actor): void
    {
        $reference = self::reference($input);
        if ($input['apache'] !== 'confirmed' || isset($record['apache_rule'])) {
            throw new RuntimeException('PROTECTION_APACHE_EVIDENCE');
        }
        $path = $candidate['path'].'/.htaccess';
        if (!AF_AGE_RuntimePaths::missing($candidate['path'], '.htaccess')) {
            throw new RuntimeException('PROTECTION_APACHE_CONFLICT');
        }
        $record['protection_journal'] = ['type' => 'rule', 'path' => $path, 'identity' => null];
        $record['prepared']['generation'] = bin2hex(random_bytes(16));
        $storage->savePlacement($record);
        $stat = AF_AGE_RuntimePaths::stat($candidate['path']);
        if (!$stat || AF_AGE_RuntimePaths::identity($stat) !== $record['prepared']['identity']) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        $mask = umask(0077);
        try {
            $file = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if (!$file) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        try {
            $stat = fstat($file);
            if (!$stat || ($stat['mode'] & 0177777) !== 0100600 || $stat['nlink'] !== 1
                || $stat['uid'] !== $candidate['owner']['uid'] || $stat['gid'] !== $candidate['owner']['gid']) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
            $record['protection_journal']['identity'] = AF_AGE_RuntimePaths::identity($stat);
            $storage->savePlacement($record);
            if (fwrite($file, self::RULE) !== strlen(self::RULE) || !fflush($file)) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
        } finally {
            fclose($file);
        }
        $record['apache_rule'] = ['identity' => AF_AGE_RuntimePaths::identity($stat), 'actor' => $actor,
            'source' => $input['source'], 'reference' => $reference, 'created' => time()];
        $record['protection_journal'] = null;
    }

    public static function ruleFingerprint(array $record, string $path): ?array
    {
        $expected = $record['apache_rule']['identity'] ?? null;
        if ($expected === null) {
            return null;
        }
        $file = $path.'/.htaccess';
        $stat = AF_AGE_RuntimePaths::stat($file);
        if (!$stat || $stat['nlink'] !== 1 || AF_AGE_RuntimePaths::identity($stat) !== $expected
            || !self::matchesRule($file, $expected, false)) {
            throw new RuntimeException('PROTECTION_APACHE_CONFLICT');
        }
        return $expected;
    }

    private static function matchesRule(string $path, array $identity, bool $partial): bool
    {
        $file = @fopen($path, 'rb');
        if (!$file) {
            return false;
        }
        try {
            $stat = fstat($file);
            if (!$stat || AF_AGE_RuntimePaths::identity($stat) !== $identity || $stat['nlink'] !== 1) {
                return false;
            }
            $bytes = fread($file, 64);
            return is_string($bytes) && ($partial ? str_starts_with(self::RULE, $bytes) : $bytes === self::RULE);
        } finally {
            fclose($file);
        }
    }

    private static function release(array &$record, array $candidate, AF_AGE_GuardStorage $storage, bool $fallback): void
    {
        self::requireEmpty($record, $candidate);
        unset($record['protection']);
        $record['prepared']['generation'] = bin2hex(random_bytes(16));
        $record['protection_journal'] = ['type' => 'release', 'path' => $candidate['path'],
            'identity' => $record['prepared']['identity'], 'fallback' => $fallback];
        $storage->savePlacement($record);
        self::removePrepared($record, $candidate, $storage);
    }

    public static function preparedOnly(?string $instance, array $candidate): bool
    {
        if ($instance === null || empty($candidate['prepared'])) {
            return false;
        }
        try {
            $record = AF_AGE_RuntimePlacement::record(new AF_AGE_GuardStorage(), $instance);
            if ($record === null || ($record['prepared']['path'] ?? null) !== $candidate['path']
                || !empty($record['protection_journal']) || !empty($record['journal'])) {
                return false;
            }
            $stat = AF_AGE_RuntimePaths::stat($candidate['path']);
            if (!$stat || AF_AGE_RuntimePaths::identity($stat) !== $record['prepared']['identity']) {
                return false;
            }
            self::requireEmpty($record, $candidate);
            self::ruleFingerprint($record, $candidate['path']);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function requireEmpty(array $record, array $candidate): void
    {
        // Never delete an installed tree. Remove only the known rule and empty root.
        $directory = @opendir($candidate['path']);
        if ($directory === false) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        try {
            while (($entry = readdir($directory)) !== false) {
                if (!in_array($entry, ['.', '..'], true) && ($entry !== '.htaccess' || !isset($record['apache_rule']))) {
                    throw new RuntimeException('PROTECTION_NOT_EMPTY');
                }
            }
        } finally {
            closedir($directory);
        }
    }

    private static function removePrepared(array &$record, array $candidate, AF_AGE_GuardStorage $storage): void
    {
        if (empty($candidate['prepared']) || $candidate['path'] !== $record['protection_journal']['path']) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        self::requireEmpty($record, $candidate);
        if (isset($record['apache_rule'])) {
            $file = $candidate['path'].'/.htaccess';
            if (AF_AGE_RuntimePaths::stat($file)) {
                self::ruleFingerprint($record, $candidate['path']);
                if (!@unlink($file) || AF_AGE_RuntimePaths::stat($file)) {
                    throw new RuntimeException('PROTECTION_CLEANUP');
                }
            } elseif (!AF_AGE_RuntimePaths::missing($candidate['path'], '.htaccess')) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
        }
        if (!@rmdir($candidate['path']) || AF_AGE_RuntimePaths::stat($candidate['path'])) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        self::completeRelease($record, $storage);
    }

    private static function completeRelease(array &$record, AF_AGE_GuardStorage $storage): void
    {
        if (!empty($record['protection_journal']['fallback'])) {
            $record['requested_profile'] = AF_AGE_RuntimePaths::EMBEDDED_RUNTIME;
        }
        unset($record['prepared'], $record['apache_rule'], $record['protection'], $record['private_exposure']);
        $record['protection_journal'] = null;
        $storage->savePlacement($record);
    }

    private static function recover(array &$record, array $placement, AF_AGE_GuardStorage $storage): void
    {
        $journal = $record['protection_journal'];
        if ($journal['type'] === 'release') {
            $profile = $record['prepared']['profile'];
            $candidate = $placement['candidates'][$profile] ?? [];
            if (($candidate['path'] ?? null) === $journal['path'] && $candidate['presence'] === 'MISSING') {
                self::completeRelease($record, $storage);
                return;
            }
            self::removePrepared($record, $candidate, $storage);
            return;
        }
        if ($journal['type'] === 'rule') {
            $candidate = $placement['effective'];
            if (empty($candidate['prepared']) || $candidate['path'].'/.htaccess' !== $journal['path']) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
            $stat = AF_AGE_RuntimePaths::stat($journal['path']);
            if ($stat && (!$journal['identity'] || AF_AGE_RuntimePaths::identity($stat) !== $journal['identity']
                || !self::matchesRule($journal['path'], $journal['identity'], true) || !@unlink($journal['path']))) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
        } else {
            $candidate = $placement['candidates'][$journal['profile']] ?? [];
            if (($candidate['path'] ?? null) !== $journal['path'] || ($placement['context']['root'] ?? null) !== $journal['root']
                || ($candidate['parent_identity'] ?? null) !== $journal['parent']) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
            $stat = AF_AGE_RuntimePaths::stat($journal['path']);
            if ($stat && (!$journal['identity'] || AF_AGE_RuntimePaths::identity($stat) !== $journal['identity']
                || !@rmdir($journal['path']))) {
                throw new RuntimeException('PROTECTION_CLEANUP');
            }
        }
        if (!AF_AGE_RuntimePaths::missing(dirname($journal['path']), basename($journal['path']))) {
            throw new RuntimeException('PROTECTION_CLEANUP');
        }
        $record['protection_journal'] = null;
        $storage->savePlacement($record);
    }
}
