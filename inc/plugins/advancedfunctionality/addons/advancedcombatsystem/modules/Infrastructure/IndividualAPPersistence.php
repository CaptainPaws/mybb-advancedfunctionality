<?php
if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/../Domain/IndividualAP.php';
require_once __DIR__.'/../Domain/Clock.php';

trait AF_ACS_IndividualAPPersistence
{
    public function individualAP(string $roundId, string $entity): ?array
    {
        $row = $this->sql('SELECT ap_budget,ap_spent,ap_version FROM '.$this->table('individual_ap')
            .' WHERE round_id=? AND entity_id=?', [$roundId, $entity])['rows'][0] ?? null;
        if ($row === null) return null;
        $budget = (int)self::integer((string)$row['ap_budget'], '2147483647', true);
        $spent = (int)self::integer((string)$row['ap_spent'], '2147483647', true);
        return ['ap'=>['current'=>AF_ACS_Clock::availableAP($budget, $spent, 0), 'maximum'=>$budget],
            'version'=>(int)self::integer((string)$row['ap_version'], '9007199254740991')];
    }

    protected function spendIndividualAP(string $roundId, string $entity, array $before, array $after): int
    {
        $spent = AF_ACS_IndividualAP::delta($before, $after);
        if ($this->sql('UPDATE '.$this->table('individual_ap')
            .' SET ap_spent=ap_spent+?,ap_version=? WHERE round_id=? AND entity_id=? AND ap_version=? AND ap_budget=? AND ap_spent=?',
            [$spent, $after['version'], $roundId, $entity, $before['version'], $before['ap']['maximum'],
                $before['ap']['maximum'] - $before['ap']['current']])['affected'] !== 1) {
            throw new RuntimeException('ACS_VERSION_CONFLICT');
        }
        return $spent;
    }
}
