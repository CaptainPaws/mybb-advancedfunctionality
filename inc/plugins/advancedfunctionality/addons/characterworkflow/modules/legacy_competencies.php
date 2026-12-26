<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/character_operations.php';

final class AF_CWF_LegacyCompetencySelection
{
    public const CONTRACT = 'af-cwf.legacy-competencies.v1';

    public function __construct(
        public readonly array $record,
        public readonly AF_ACS_StartingCompetencyPolicy $policy,
        public readonly int $classLimit,
    ) {}

    public static function read(array $payload): self
    {
        $record = af_atf_cmp_read_record($payload['selection'] ?? null);
        $limits = $payload['limits'] ?? [];
        $general = $limits['general'] ?? null;
        $class = $limits['class'] ?? null;
        $ranks = $limits['ranks'] ?? null;
        $cutoff = $limits['cutoff'] ?? null;
        if (($payload['contract'] ?? '') !== self::CONTRACT || !$record || ($general !== null && (!is_int($general) || $general < 0))
            || !is_int($class) || $class < 0 || !is_array($ranks) || !array_is_list($ranks) || !is_int($cutoff) || $cutoff < 1) {
            throw new RuntimeException('operation_recovery_required');
        }
        $policy = AF_ACS_StartingCompetencyPolicy::fromSettings([
            AF_ACS_StartingCompetencyPolicy::LIMIT=>$general,
            AF_ACS_StartingCompetencyPolicy::RANKS=>implode(',',$ranks),
            AF_ACS_StartingCompetencyPolicy::CUTOFF=>$cutoff,
        ]);
        if (!$policy->valid || $policy->ranks !== $ranks || $policy->version() !== $record['policy']
            || (!$record['items'] && !$record['grants'])) throw new RuntimeException('operation_recovery_required');
        $selection = new self($record,$policy,$class);
        if (min($selection->quota()['remaining']) < 0) throw new RuntimeException('operation_recovery_required');
        $keys = [];
        foreach ([...$record['grants'],...$record['items']] as $row) {
            if (isset($keys[$row['key']])
                || (($row['group'] ?? null) === 'general' && !in_array($row['rank'],$policy->ranks,true))) {
                throw new RuntimeException('operation_recovery_required');
            }
            $keys[$row['key']] = true;
        }
        return $selection;
    }

    public function payload(): array
    {
        return ['contract'=>self::CONTRACT,'selection'=>$this->record,'limits'=>[
            'general'=>$this->policy->limit, 'class'=>$this->classLimit, 'ranks'=>$this->policy->ranks, 'cutoff'=>$this->policy->cutoff,
        ]];
    }

    public function quota(): array
    {
        $used = ['general'=>0,'class'=>0];
        foreach ($this->record['items'] as $item) $used[$item['group']]++;
        $limit = ['general'=>$this->policy->ranks ? ($this->policy->limit ?? 0) : 0,'class'=>$this->classLimit];
        return ['used'=>$used,'remaining'=>['general'=>$limit['general']-$used['general'],'class'=>$limit['class']-$used['class']]];
    }
}

final class AF_CWF_LegacyCompetencies
{
    public const TYPE = AF_CWF_CharacterOperationType::LegacyCompetencies;

    public static function enabled(): bool
    {
        return function_exists('af_cwf_is_enabled') && af_cwf_is_enabled() && af_atf_spec_boot()
            && function_exists('af_charactersheets_is_enabled') && af_charactersheets_is_enabled();
    }

    public static function mode(): ?string
    {
        return AF_ACS_StartingCompetencyPolicy::confirmationMode($GLOBALS['mybb']->settings);
    }

    public static function read(int $tid): ?AF_CWF_CharacterOperation
    {
        $operation = AF_CWF_CharacterOperationStore::read($tid,self::TYPE);
        if ($operation !== null) AF_CWF_LegacyCompetencySelection::read($operation->payload);
        return $operation;
    }

    /** Only confirmed additions cross the owner/read boundary. */
    public static function sources(int $tid, int $sheetId): array
    {
        if (!AF_CWF_CharacterOperationStore::ready()) {
            // An uninstalled extension has no sources. A partial installation must fail closed.
            if (!$GLOBALS['db']->table_exists(AF_CWF_CharacterOperationStore::OPERATIONS)
                && !$GLOBALS['db']->table_exists(AF_CWF_CharacterOperationStore::HISTORY)) return [];
            throw new RuntimeException('operation_recovery_required');
        }
        $operation = self::read($tid);
        if ($operation?->state !== AF_CWF_CharacterOperationState::Completed) return [];
        $selection = AF_CWF_LegacyCompetencySelection::read($operation->payload);
        return AF_ACS_StartingCompetencies::sources($selection->record,$sheetId,
            self::TYPE->value.':'.$tid.':'.$operation->revision,'legacy-starting-competencies');
    }

    /** Native forum ACL applies to both the current source thread and the review queue. */
    public static function forumAccess(int $fid): ?array
    {
        $forum = get_forum($fid);
        $permissions = forum_permissions($fid);
        if (empty($forum['active']) || !empty($forum['password']) || empty($permissions['canview'])
            || empty($permissions['canviewthreads'])) return null;
        foreach (explode(',',(string)($forum['parentlist'] ?? '')) as $parent) {
            if ((int)$parent <= 0 || (int)$parent === $fid) continue;
            $ancestor = get_forum((int)$parent);
            if (!$ancestor || !empty($ancestor['password']) || empty($ancestor['active'])) return null;
        }
        return $permissions;
    }

    public static function canViewThread(array $thread): bool
    {
        global $mybb;
        $uid = (int)($mybb->user['uid'] ?? 0);
        $fid = (int)($thread['fid'] ?? 0);
        if (!$uid || !$fid || (int)($thread['visible'] ?? 0) !== 1) return false;
        $permissions = self::forumAccess($fid);
        return $permissions !== null && (empty($permissions['canonlyviewownthreads']) || $uid === (int)$thread['uid']);
    }

    public static function canReviewForum(int $fid): bool
    {
        global $mybb;
        if (!af_cwf_is_allowed_forum($fid) || !af_charactersheets_user_can_accept($mybb->user,$fid)) return false;
        return !empty($mybb->usergroup['cancp']) || !empty($mybb->user['issupermod'])
            || !empty($mybb->usergroup['issupermod']) || is_moderator($fid,'caneditposts');
    }

    public static function canCorrect(int $fid): bool
    {
        global $mybb;
        return self::canReviewForum($fid) && af_charactersheets_user_can_staff_reset($mybb->user,$fid);
    }

    /** Authoritative character identity, re-read on the writer before mutating. */
    public static function subject(int $tid, bool $staff, bool $locked = false): ?array
    {
        global $db, $mybb;
        if ($tid <= 0 || !self::enabled() || !af_kb_can_view()) return null;
        $uid = (int)($mybb->user['uid'] ?? 0);
        $suffix = $locked ? ' FOR UPDATE' : '';
        $thread = $db->fetch_array(AF_CWF_CharacterOperationStore::query('SELECT * FROM '.TABLE_PREFIX.'threads WHERE tid='.$tid.$suffix));
        if (!$thread || !self::canViewThread($thread) || !af_cwf_is_allowed_forum((int)$thread['fid'])
            || ($staff ? !self::canReviewForum((int)$thread['fid']) : $uid !== (int)$thread['uid'])) return null;
        $accept = $db->fetch_array(AF_CWF_CharacterOperationStore::query('SELECT * FROM '.TABLE_PREFIX.AF_CS_TABLE.' WHERE tid='.$tid.$suffix));
        $workflow = $db->fetch_array(AF_CWF_CharacterOperationStore::query('SELECT * FROM '.TABLE_PREFIX.AF_CWF_TABLE.' WHERE tid='.$tid.$suffix));
        $sheets = AF_CWF_CharacterOperationStore::query('SELECT * FROM '.TABLE_PREFIX.AF_CS_SHEETS_TABLE.' WHERE tid='.$tid.' LIMIT 2'.$suffix);
        $sheet = $db->fetch_array($sheets);
        if (!$sheet || $db->fetch_array($sheets) || !$accept || empty($accept['accepted'])
            || (int)($accept['accepted_at'] ?? 0) <= 0 || (int)$sheet['uid'] !== (int)$thread['uid']
            || (int)$accept['uid'] !== (int)$thread['uid']
            || !in_array($workflow['state'] ?? '', [AF_CWF_STATE_APPROVED,AF_CWF_STATE_ACCEPTED,AF_CWF_STATE_TRANSFERRED], true)
            || ((int)$workflow['accepted_at'] > 0 && (int)$workflow['accepted_at'] !== (int)$accept['accepted_at'])) return null;
        return ['sheet'=>$sheet,'thread'=>$thread,'accepted_at'=>(int)$accept['accepted_at']];
    }

    public static function eligible(array $subject, AF_ACS_StartingCompetencyPolicy $policy): bool
    {
        return $policy->valid && $policy->cutoff !== null && $subject['accepted_at'] < $policy->cutoff
            && af_atf_cmp_stored((int)$subject['sheet']['tid']) === '';
    }

    /** Read fresh server settings on the same writer before creating or approving an operation. */
    private static function configuration(bool $locked = false): array
    {
        global $db;
        $policy = AF_ACS_StartingCompetencyPolicy::class;
        $names = array_map([AF_CWF_CharacterOperationStore::class,'literal'], [$policy::LIMIT,$policy::RANKS,$policy::CUTOFF,$policy::MODE]);
        $query = AF_CWF_CharacterOperationStore::query('SELECT name,value FROM '.TABLE_PREFIX.'settings WHERE name IN ('
            .implode(',',$names).')'.($locked ? ' FOR SHARE' : ''));
        $settings = [];
        while ($row = $db->fetch_array($query)) {
            if (isset($settings[$row['name']])) throw new RuntimeException('operation_configuration');
            $settings[$row['name']] = $row['value'];
        }
        return [AF_ACS_StartingCompetencyPolicy::fromSettings($settings), AF_ACS_StartingCompetencyPolicy::confirmationMode($settings)];
    }

    private static function validate(array $context, array $items, ?array $stored = null): AF_ACS_StartingCompetencyResult
    {
        return af_atf_cmp_validate($context['catalog_context'],$items,$stored,$context['learned']);
    }

    private static function candidate(array $context, array $record): AF_CWF_LegacyCompetencySelection
    {
        $catalog = $context['catalog_context'];
        return new AF_CWF_LegacyCompetencySelection($record,$catalog['policy'],(int)($catalog['rules']['limit'] ?? 0));
    }

    private static function hasGrant(array $context, array $record): bool
    {
        if ($record['items']) return true;
        foreach ($record['grants'] as $grant) {
            if (($context['learned'][$grant['key']]->value ?? 0) < $grant['rank']) return true;
        }
        return false;
    }

    /** Opaque acknowledgement of precisely the validated proposal, current character and operation revision. */
    private static function permit(array $subject, ?AF_CWF_CharacterOperation $previous, string $mode,
        AF_CWF_LegacyCompetencySelection $candidate): string
    {
        return af_atf_spec_token(['key'=>self::TYPE->value,'definition_version'=>[
            $subject['accepted_at'], (int)$subject['sheet']['uid'], $previous?->revision ?? 0, $mode, $candidate->payload(),
        ]], -(int)$subject['sheet']['tid']);
    }

    private static function correctionContext(array $subject, AF_CWF_CharacterOperation $previous): ?array
    {
        $selection = AF_CWF_LegacyCompetencySelection::read($previous->payload);
        $context = af_cs_legacy_starting_context($subject['sheet'],$selection->policy);
        if ($context === null || af_atf_cmp_stored((int)$subject['sheet']['tid']) !== '') return null;
        $baseline = self::validate($context,[]);
        if ($baseline->record === null || $baseline->record['class'] !== $selection->record['class']
            || $baseline->record['class_version'] !== $selection->record['class_version']
            || $baseline->record['grants'] !== $selection->record['grants']
            || self::candidate($context,$baseline->record)->classLimit !== $selection->classLimit) return null;
        // Historical references must still be verifiable even when a reviewer removes them.
        $catalog = $context['catalog_context']['catalog'];
        foreach ($selection->record['items'] as $row) {
            $definition = $catalog[$row['key']] ?? null;
            if (!$definition || !af_kb_specialization_same_pin($row['definition_version'],$definition['definition_version'])
                || $row['category'] !== $definition['category_key']) return null;
        }
        return $context;
    }

    private static function parseSelection(array $context, int $tid, string $raw): array
    {
        $health = self::validate($context,[]);
        if ($health->error !== null) return [[], $health];
        $handles = af_atf_cmp_handles($context['catalog_context'],-$tid);
        $tokens = af_atf_spec_tokens($raw);
        $items = $tokens === null ? null : af_atf_cmp_selection($tokens,$handles);
        return [$handles, $items === null ? new AF_ACS_StartingCompetencyResult('stale') : self::validate($context,$items)];
    }

    /** Read-only. Pending applications and completed grants cannot reserve or spend another right here. */
    public static function preview(array $subject, string $raw, bool $correction): ?array
    {
        $tid = (int)$subject['sheet']['tid'];
        if (!AF_CWF_CharacterOperationStore::ready()) return null;
        $previous = self::read($tid);
        if ($correction) {
            if ($previous?->state !== AF_CWF_CharacterOperationState::Completed || !self::canCorrect((int)$subject['thread']['fid'])) return null;
            $context = self::correctionContext($subject,$previous);
            $mode = 'correction';
        } else {
            [$policy,$mode] = self::configuration();
            if ($mode === null || !self::eligible($subject,$policy)
                || in_array($previous?->state,[AF_CWF_CharacterOperationState::Pending,AF_CWF_CharacterOperationState::Completed],true)) return null;
            $context = af_cs_legacy_starting_context($subject['sheet'],$policy);
        }
        if ($context === null) return ['error'=>af_cwf_cmp_label('validation_unavailable')];

        [$handles,$result] = self::parseSelection($context,$tid,$raw);
        $view = af_cs_legacy_starting_public($context,$handles,$result);
        if ($result->record !== null && $view['preview'] !== null && self::hasGrant($context,$result->record)) {
            $candidate = self::candidate($context,$result->record);
            $view['confirmation'] = ['permit'=>self::permit($subject,$previous,$mode,$candidate),
                'mode'=>$mode,'revision'=>$previous?->revision ?? 0] + $candidate->quota();
        }
        return $view;
    }

    public static function reviewValidation(array $subject, AF_CWF_CharacterOperation $operation): string
    {
        try {
            [$policy,$mode] = self::configuration();
            if ($mode === null) return 'validation_unavailable';
            return self::revalidate($subject,$operation,$policy);
        } catch (Throwable $failure) {
            return 'validation_unavailable';
        }
    }

    private static function revalidate(array $subject, AF_CWF_CharacterOperation $operation, AF_ACS_StartingCompetencyPolicy $policy): string
    {
        if (!self::eligible($subject,$policy) || $operation->initiator !== (int)$subject['sheet']['uid']) return 'selection_changed';
        $saved = AF_CWF_LegacyCompetencySelection::read($operation->payload);
        $context = af_cs_legacy_starting_context($subject['sheet'],$policy);
        if ($context === null) return 'validation_unavailable';
        $check = self::validate($context,$saved->record['items'],$saved->record);
        if ($check->record === null || !self::hasGrant($context,$check->record)
            || self::candidate($context,$check->record)->payload() !== $operation->payload) return 'selection_changed';
        return af_cs_legacy_starting_result($context,$check->record) === null ? 'validation_unavailable' : '';
    }

    /**
     * An explicit registered action, never a generic field update.
     * SPEC-02 advisory lock -> source identity rows -> operation row -> append event -> commit.
     */
    public static function execute(int $tid, AF_CWF_CharacterOperationAction $action, int $revision,
        string $raw, string $permit, bool $acknowledged, string $reason): string
    {
        global $db, $mybb;
        if (!self::enabled() || !AF_CWF_CharacterOperationStore::ready()) return 'operation_configuration';
        if (!preg_match('//u',$reason) || my_strlen($reason) > 500) return 'reason_invalid';
        $staff = $action !== AF_CWF_CharacterOperationAction::Submit;
        if (!self::subject($tid,$staff)) return 'operation_denied';
        if (!af_atf_spec_lock($tid)) return 'operation_retry';

        AF_CWF_CharacterOperationStore::query('START TRANSACTION');
        try {
            $subject = self::subject($tid,$staff,true);
            if (!$subject || ($action === AF_CWF_CharacterOperationAction::Correct && !self::canCorrect((int)$subject['thread']['fid']))) {
                return 'operation_denied';
            }
            $previous = AF_CWF_CharacterOperationStore::read($tid,self::TYPE,true);
            if ($previous !== null) AF_CWF_LegacyCompetencySelection::read($previous->payload);
            $actor = (int)$mybb->user['uid'];
            $state = $previous?->state;
            if ($action === AF_CWF_CharacterOperationAction::Submit && in_array($state, [
                AF_CWF_CharacterOperationState::Completed, AF_CWF_CharacterOperationState::Pending,
            ], true)) return $state->value;
            if ($action === AF_CWF_CharacterOperationAction::Approve && $state === AF_CWF_CharacterOperationState::Completed) return $state->value;
            if (($previous?->revision ?? 0) !== $revision) return 'operation_state_changed';

            if (in_array($action,[AF_CWF_CharacterOperationAction::Approve,AF_CWF_CharacterOperationAction::Reject],true)) {
                if ($state !== AF_CWF_CharacterOperationState::Pending || $previous->mode !== 'manual') return 'operation_state_changed';
                $mode = $previous->mode;
                $payload = $previous->payload;
                $diagnostic = '';
                $next = AF_CWF_CharacterOperationState::Rejected;
                if ($action === AF_CWF_CharacterOperationAction::Approve) {
                    [$policy,$configuredMode] = self::configuration(true);
                    if ($configuredMode === null) return 'operation_configuration';
                    $diagnostic = self::revalidate($subject,$previous,$policy);
                    if ($diagnostic === 'validation_unavailable') return $diagnostic;
                    $next = $diagnostic === '' ? AF_CWF_CharacterOperationState::Completed : AF_CWF_CharacterOperationState::Conflict;
                    if ($diagnostic !== '') $action = AF_CWF_CharacterOperationAction::Conflict;
                    $reason = '';
                }
            } else {
                $correction = $action === AF_CWF_CharacterOperationAction::Correct;
                if ($correction) {
                    if ($state !== AF_CWF_CharacterOperationState::Completed || $reason === '') return 'operation_denied';
                    $mode = $previous->mode;
                    $context = self::correctionContext($subject,$previous);
                } elseif ($action === AF_CWF_CharacterOperationAction::Submit) {
                    [$policy,$mode] = self::configuration(true);
                    if ($mode === null || !self::eligible($subject,$policy)) return 'operation_configuration';
                    $context = af_cs_legacy_starting_context($subject['sheet'],$policy);
                    $reason = '';
                } else {
                    return 'operation_denied';
                }
                if ($context === null) return 'validation_unavailable';
                [, $result] = self::parseSelection($context,$tid,$raw);
                if ($result->record === null || !self::hasGrant($context,$result->record)
                    || af_cs_legacy_starting_result($context,$result->record) === null) return 'selection_changed';
                $candidate = self::candidate($context,$result->record);
                $payload = $candidate->payload();
                if ($correction && $payload === $previous->payload) return 'selection_unchanged';
                if (!$acknowledged || !hash_equals(self::permit($subject,$previous,$correction ? 'correction' : $mode,$candidate),$permit)) {
                    return 'confirmation_required';
                }
                $diagnostic = '';
                $next = !$correction && $mode === 'manual' ? AF_CWF_CharacterOperationState::Pending : AF_CWF_CharacterOperationState::Completed;
            }

            AF_CWF_CharacterOperationStore::append($previous,self::TYPE,$tid,$next,$action,$mode,$actor,$payload,$reason,$diagnostic);
            AF_CWF_CharacterOperationStore::query('COMMIT');
            $committed = true;
            return $action === AF_CWF_CharacterOperationAction::Correct ? 'corrected' : $next->value;
        } finally {
            if (empty($committed)) $db->write_query('ROLLBACK',true);
        }
    }
}
