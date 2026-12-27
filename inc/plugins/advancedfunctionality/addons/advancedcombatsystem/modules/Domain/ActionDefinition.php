<?php
declare(strict_types=1);
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/CheckPolicy.php';
require_once __DIR__.'/OperationCost.php';

final class AF_ACS_ActionDefinition
{
    public const TYPE='action_def';
    public const CATEGORIES=['combat','defensive','exploration','social','medical','technical','crafting','environment'];
    public const CONSEQUENCES=['recover_ep','heal','status','reveal','inventory_grant','inventory_consume','object','progress','balance_debit','balance_refund','implant_install','implant_remove','implant_activate','implant_deactivate','implant_damage','implant_repair'];

    public readonly AF_ACS_ActionDefinitionRef $reference;
    public readonly AF_ACS_CheckDefinition $check;
    public readonly AF_ACS_ExecutionMode $mode;
    public readonly array $costs;

    public function __construct(public readonly array $data, string $fingerprint)
    {
        $fields=['schema','key','version','name','description','icon','category','enabled','gm_template','contexts',
            'performer','target','check','mode','costs','retry','max_attempts','consequences','capabilities','group_policy','group_actor'];
        if (array_diff(array_keys($data),$fields) || ($data['schema']??null)!=='acs.action.definition.v1'
            || !self::token($data['key']??null) || !self::token($data['version']??null)
            || !preg_match('/\Asha256:[a-f0-9]{64}\z/D',$fingerprint)
            || !in_array($data['category']??null,self::CATEGORIES,true)
            || !is_bool($data['enabled']??null) || !is_bool($data['gm_template']??null)
            || !in_array($data['performer']??null,['character'],true)
            || !in_array($data['target']??null,['self','object','participant'],true)
            || !in_array($data['retry']??null,['conditions_changed','gm_permission','definition_allows'],true)) {
            throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        }
        if ($data['retry']==='definition_allows') {
            if (!is_int($data['max_attempts']??null) || $data['max_attempts']<2 || $data['max_attempts']>20) {
                throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
            }
        } elseif (array_key_exists('max_attempts',$data)) {
            throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        }
        self::labels($data['name']??null,191);
        self::labels($data['description']??null,2000);
        if (isset($data['icon']) && !self::token($data['icon'])) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        $contexts=self::list($data['contexts']??null,4);
        if (!$contexts || array_diff($contexts,['outside','session','encounter'])) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        $mode=is_string($data['mode']??null)?AF_ACS_ExecutionMode::tryFrom($data['mode']):null;
        if ($mode===null) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        $this->mode=$mode;
        $this->reference=new AF_ACS_ActionDefinitionRef(self::TYPE,$data['key'],$data['version'],$fingerprint);
        $this->check=(new AF_ACS_CheckPolicy)->definition($data['check']??[],$this->reference);
        $costs=[];
        foreach (self::list($data['costs']??null,12) as $row) {
            if (!is_array($row) || array_diff(array_keys($row),['kind','amount','resource'])
                || !in_array($row['kind']??null,['ap','ep','item','tool','time','token'],true)
                || !is_int($row['amount']??null) || $row['amount']<1
                || (isset($row['resource']) && !self::token($row['resource']))) throw new DomainException('ACS_ACTION_COST_INVALID');
            $kind=AF_ACS_CostKind::from($row['kind']);
            $owner=match ($kind) {
                AF_ACS_CostKind::Item,AF_ACS_CostKind::Tool=>'advancedinventory',
                AF_ACS_CostKind::Token=>'balance',
                default=>'acs',
            };
            $costs[]=new AF_ACS_OperationCost($kind,$kind===AF_ACS_CostKind::Tool?AF_ACS_CostOperation::Require:AF_ACS_CostOperation::Spend,
                $owner,$row['amount'],$row['resource']??null);
        }
        $this->costs=$costs;
        foreach (self::list($data['capabilities']??null,16) as $capability) if (!self::token($capability)) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        $degrees=array_merge(['success','failure'],array_column($this->check->degrees,'key'));
        $consequences=$data['consequences']??null;
        if (!is_array($consequences) || array_diff(array_keys($consequences),$degrees)) throw new DomainException('ACS_ACTION_CONSEQUENCE_INVALID');
        foreach ($consequences as $operations) foreach (self::list($operations,12) as $effect) {
            if (!is_array($effect) || array_diff(array_keys($effect),['kind','amount','key','level','slot'])
                || !in_array($effect['kind']??null,self::CONSEQUENCES,true)
                || (isset($effect['key']) && !self::token($effect['key']))
                || (isset($effect['amount']) && (!is_int($effect['amount']) || $effect['amount']<1))
                || ($effect['kind']==='reveal' && (!self::token($effect['key']??null)
                    || !in_array($effect['level']??null,['suspected','detected','identified'],true) || isset($effect['amount'])))
                || (str_starts_with($effect['kind'],'implant_') && (!self::token($effect['key'] ?? null) || isset($effect['amount'])))
                || ($effect['kind']==='implant_install' ? !self::token($effect['slot'] ?? null) : array_key_exists('slot',$effect))
                || ($effect['kind']!=='reveal' && array_key_exists('level',$effect))) {
                throw new DomainException('ACS_ACTION_CONSEQUENCE_INVALID');
            }
        }
        if ($this->check->audience===AF_ACS_EventAudience::Group) {
            if (($data['group_policy']??null)!=='designated_actor' || $contexts!==['encounter']
                || (isset($data['group_actor']) && (!is_string($data['group_actor']) || !preg_match('/\A[1-9][0-9]{0,19}\z/D',$data['group_actor'])))) {
                throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
            }
        } elseif (isset($data['group_actor']) || isset($data['group_policy'])) {
            throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        }
    }

    private static function token(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}\z/D',$value)===1;
    }

    private static function list(mixed $values, int $limit): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values)>$limit) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        return $values;
    }

    private static function labels(mixed $labels, int $length): void
    {
        if (!is_array($labels) || count($labels)!==2) throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        foreach (['ru','en'] as $locale) if (!is_string($labels[$locale]??null) || trim($labels[$locale])===''
            || !mb_check_encoding($labels[$locale],'UTF-8') || mb_strlen($labels[$locale])>$length) {
            throw new DomainException('ACS_ACTION_DEFINITION_INVALID');
        }
    }
}
