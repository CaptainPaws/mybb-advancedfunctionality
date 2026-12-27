<?php

if (!defined('IN_MYBB')) { die('No direct access'); }
require_once __DIR__.'/Store.php';

final class AF_Pets_Collection
{
    public const RECOVERY_SECONDS = 28800;
    private const PAGE_SIZE = 20;

    public function __construct(private AF_Pets_Store $store) {}

    public function read(int $actor, int $petId): ?array
    {
        self::assertActor($actor);
        $row = $this->instance($petId);
        return $row && (int)$row['owner_uid'] === $actor ? $this->project($row) : null;
    }

    public function page(int $actor, int $after, string $phase = ''): array
    {
        self::assertActor($actor);
        return $this->listInstances($actor, $after, $phase);
    }

    public function summary(int $actor, ?int $sheetId = null): array
    {
        self::assertActor($actor);
        return $this->listInstances($actor,0,'',3,$sheetId)['items'];
    }

    public function adminPage(int $owner, int $after): array
    {
        self::assertAdmin();
        return $this->listInstances($owner, $after);
    }

    private function listInstances(int $owner, int $after, string $phase = '', int $limit = self::PAGE_SIZE, ?int $sheetId = null): array
    {
        $pets = $this->store->table('af_pets_instances');
        $battle = $this->store->table('af_pets_battle');
        $filter = $owner > 0 ? ' AND p.owner_uid=?' : '';
        $params = $owner > 0 ? [max(0,$after),$owner] : [max(0,$after)];
        $priority = '';
        if ($sheetId !== null) {
            $filter .= ' AND (b.character_key=? OR b.pet_id IS NULL)';
            $params[] = $sheetId;
            $priority = 'b.pet_id IS NULL, ';
        }
        if ($phase === 'kennel') {
            $filter .= ' AND b.pet_id IS NULL';
        } elseif (in_array($phase,['pending','active','return_pending'],true)) {
            $filter .= ' AND b.phase=?';
            $params[] = $phase;
        }
        $rows = $this->store->rows("SELECT p.*,b.phase,b.character_key FROM {$pets} p LEFT JOIN {$battle} b ON b.pet_id=p.pet_id
            WHERE p.pet_id>?{$filter} ORDER BY {$priority}p.pet_id LIMIT ".($limit+1), $params);
        $more = count($rows) > $limit;
        if ($more) array_pop($rows);
        return ['items'=>array_map($this->project(...), $rows), 'next_after'=>$more ? (int)end($rows)['pet_id'] : null];
    }

    public function adminRead(int $petId): ?array
    {
        self::assertAdmin();
        $row = $this->instance($petId);
        if (!$row) return null;
        $history = $this->store->table('af_pets_operations');
        $battle = $this->store->table('af_pets_battle');
        return $this->project($row) + [
            'history'=>$this->store->rows("SELECT operation_key,command,status,receipt_json,created_at FROM {$history}
                WHERE pet_id=? ORDER BY created_at DESC,operation_key DESC LIMIT 50",[$petId]),
            'reserve'=>$this->store->rows("SELECT * FROM {$battle} WHERE pet_id=?",[$petId])[0] ?? null,
        ];
    }

    public function adminReceipt(string $operation): ?array
    {
        self::assertAdmin();
        if (!preg_match('/\A[a-zA-Z0-9_.:-]{1,128}\z/D',$operation)) throw new RuntimeException('PETS_OPERATION_INVALID');
        $table = $this->store->table('af_pets_operations');
        return $this->store->rows("SELECT * FROM {$table} WHERE operation_key=?",[$operation])[0] ?? null;
    }

    public function battleContext(int $actor, int $petId): ?array
    {
        self::assertActor($actor);
        $pets = $this->store->table('af_pets_instances');
        $battle = $this->store->table('af_pets_battle');
        $row = $this->store->rows("SELECT b.session_id,b.encounter_id,b.phase,b.operation_key,b.snapshot_json
            FROM {$battle} b JOIN {$pets} p ON p.pet_id=b.pet_id WHERE p.pet_id=? AND p.owner_uid=?",[$petId,$actor])[0] ?? null;
        if (!$row) return null;
        $snapshot = self::decode($row['snapshot_json']);
        return ['session_id'=>(string)$row['session_id'],'encounter_id'=>(string)$row['encounter_id'],
            'reservation'=>$row['operation_key'],'phase'=>$row['phase'],'entity_id'=>$snapshot['entity_id']??null,
            'eligible_round'=>$snapshot['eligible_round']??null];
    }

    public function adminGrant(int $uid, string $species, string $operation, string $reason): array
    {
        global $mybb;
        self::assertAdmin();
        self::assertMutation((int)$mybb->user['uid']);
        if ($uid < 1 || !get_user($uid)) throw new RuntimeException('PETS_OWNER_UNAVAILABLE');
        $reason = trim($reason);
        if ($reason === '' || my_strlen($reason) > 255) throw new RuntimeException('PETS_INVALID_REASON');
        $actor = (int)$mybb->user['uid'];
        return $this->command('grant', $operation, $actor, [$uid,$species,$reason], function () use ($uid,$species,$reason,$operation) {
            return $this->grant($uid, $species, 'admin', $operation, 0, $reason);
        });
    }

    /** Explicit ACP transition to the exact published definition shown at confirmation. */
    public function adminAdoptSpecies(int $petId, int $owner, int $version, string $fingerprint, string $operation, string $reason): array
    {
        global $mybb;
        self::assertAdmin();
        $actor = (int)$mybb->user['uid'];
        self::assertMutation($actor);
        $reason = trim($reason);
        if ($reason === '' || my_strlen($reason) > 255) throw new RuntimeException('PETS_INVALID_REASON');
        return $this->command('adopt_species',$operation,$actor,[$petId,$owner,$version,$fingerprint,$reason],
            function () use ($petId,$owner,$version,$fingerprint,$reason) {
                $pet = $this->lockedKennel($owner,$petId,$version);
                if (self::decode($pet['progress_json'])) throw new RuntimeException('PETS_PROGRESS_MIGRATION_UNAVAILABLE');
                $before = self::decode($pet['species_json']);
                $after = self::species($pet['species_key']);
                if (!$after || $after['max_hp'] === null || !hash_equals($after['definition_version']['fingerprint'],$fingerprint)
                    || !preg_match('/^1\.[0-9]+$/D',$before['definition_version']['declared_version'] ?? '')) {
                    throw new RuntimeException('PETS_SPECIES_CHANGED');
                }
                if (af_kb_specialization_same_pin($before['definition_version'],$after['definition_version'])) {
                    throw new RuntimeException('PETS_SPECIES_UNCHANGED');
                }
                $maximum = $after['max_hp'];
                $hp = min($pet['hp_units'],$maximum*self::RECOVERY_SECONDS);
                $pin = self::speciesPin($after);
                $table = $this->store->table('af_pets_instances');
                $this->store->execute("UPDATE {$table} SET species_json=?,hp_units=?,max_hp=?,recovery_at=?,version=version+1
                    WHERE pet_id=? AND version=?",[self::json($pin),$hp,$maximum,$pet['recovery_at'],$petId,$version]);
                return ['pet_id'=>$petId,'version'=>$version+1,'reason'=>$reason,'hp'=>intdiv($hp,self::RECOVERY_SECONDS),
                    'species_before'=>$before['definition_version'],'species_version'=>$after['definition_version']];
            });
    }

    private static function speciesPin(array $definition): array
    {
        return array_intersect_key($definition,array_flip(['key','definition_version','title','icon_url','rules']));
    }

    private function grant(int $uid, string $species, string $source, string $event, int $index, string $reason, ?array $quotedPin = null): array
    {
        $fingerprint = self::fingerprint([$uid,$species,$reason,$quotedPin]);
        $table = $this->store->table('af_pets_instances');
        $old = $this->store->rows("SELECT pet_id,grant_fingerprint FROM {$table}
            WHERE source_system=? AND source_event=? AND grant_index=? FOR UPDATE",[$source,$event,$index])[0] ?? null;
        if ($old) {
            if ($old['grant_fingerprint'] !== $fingerprint) throw new RuntimeException('PETS_OPERATION_CONFLICT');
            return ['pet_id'=>(int)$old['pet_id'],'version'=>1,'owner_uid'=>$uid,'reason'=>$reason,'source_event'=>$event];
        }
        $definition = self::species($species);
        if ($definition === null || $definition['max_hp'] === null) throw new RuntimeException('PETS_SPECIES_UNAVAILABLE');
        if ($quotedPin !== null && !af_kb_specialization_same_pin($quotedPin,$definition['definition_version'])) {
            throw new RuntimeException('PETS_SPECIES_CHANGED');
        }
        if (!in_array($source, $definition['rules']['sources'], true) || !empty($definition['rules']['acquisition'])) {
            throw new RuntimeException('PETS_SOURCE_NOT_AUTHORIZED');
        }
        $max = $definition['max_hp'];
        $pin = self::speciesPin($definition);
        $petId = $this->store->execute("INSERT INTO {$table}
            (owner_uid,species_key,species_json,pet_name,hp_units,max_hp,recovery_at,life_state,progress_json,version,
             source_system,source_event,grant_index,grant_fingerprint,created_at)
            VALUES (?,?,?,?,?,?,?,'alive','{}',1,?,?,?,?,?)",
            [$uid,$species,self::json($pin),$definition['title'],$max*self::RECOVERY_SECONDS,$max,time(),$source,$event,$index,$fingerprint,time()],true);
        return ['pet_id'=>$petId,'version'=>1,'owner_uid'=>$uid,'reason'=>$reason,'source_event'=>$event,'species_version'=>$pin['definition_version']];
    }

    public function shopQuote(string $species): array
    {
        $definition = self::species($species);
        if (!$definition || $definition['max_hp'] === null || !in_array('shop',$definition['rules']['sources'],true)
            || !empty($definition['rules']['acquisition'])) throw new RuntimeException('PETS_SPECIES_UNAVAILABLE');
        return $definition['definition_version'];
    }

    /** The caller's existing Shop writer owns COMMIT; a paid line is resolved by Shop. */
    public function deliverShopLine(int $actor, int $orderId, int $line): void
    {
        self::assertActor($actor);
        if (!af_is_addon_enabled('advancedshop') || !function_exists('af_advancedshop_pet_paid_line')) {
            throw new RuntimeException('PETS_ORDER_UNCONFIRMED');
        }
        $item = af_advancedshop_pet_paid_line($actor,$orderId,$line);
        if ($item['qty'] < 1 || $item['qty'] > 1000) throw new RuntimeException('PETS_ORDER_UNCONFIRMED');
        $event = $orderId.':'.$line;
        for ($index=0; $index<$item['qty']; $index++) {
            $request = [$actor,$item['kb_key'],$event,$index,$item['pet_definition']];
            $this->writeCommand('shop_grant','shop:'.$event.':'.$index,$actor,$request,
                fn(): array => $this->grant($actor,$item['kb_key'],'shop',$event,$index,'paid_order_line',$item['pet_definition']));
        }
    }

    public function rename(int $actor, int $petId, int $version, string $name, string $operation): array
    {
        self::assertMutation($actor);
        $name = trim($name);
        if ($name === '' || my_strlen($name) > 191 || preg_match('/[[:cntrl:]]/u', $name) !== 0) {
            throw new RuntimeException('PETS_INVALID_NAME');
        }
        return $this->command('rename',$operation,$actor,[$petId,$version,$name],function () use ($actor,$petId,$version,$name) {
            $pet = $this->lockedKennel($actor,$petId,$version);
            $table = $this->store->table('af_pets_instances');
            $this->store->execute("UPDATE {$table} SET pet_name=?,hp_units=?,recovery_at=?,version=version+1
                WHERE pet_id=? AND version=?",[$name,$pet['hp_units'],$pet['recovery_at'],$petId,$version]);
            return ['pet_id'=>$petId,'version'=>$version+1,'reason'=>'owner_rename'];
        });
    }

    public function materialize(int $actor, int $petId, int $version, string $operation): array
    {
        self::assertMutation($actor);
        return $this->command('materialize',$operation,$actor,[$petId,$version],function () use ($actor,$petId,$version) {
            $pet = $this->lockedKennel($actor,$petId,$version);
            $table = $this->store->table('af_pets_instances');
            $this->store->execute("UPDATE {$table} SET hp_units=?,recovery_at=?,version=version+1
                WHERE pet_id=? AND version=?",[$pet['hp_units'],$pet['recovery_at'],$petId,$version]);
            return ['pet_id'=>$petId,'version'=>$version+1,'reason'=>'kennel_materialize',
                'hp'=>intdiv($pet['hp_units'],self::RECOVERY_SECONDS)];
        });
    }

    public function offerTransfer(int $actor, int $petId, int $version, int $recipient, string $operation): array
    {
        self::assertMutation($actor);
        if ($recipient < 1 || $recipient === $actor || !get_user($recipient)) throw new RuntimeException('PETS_OWNER_UNAVAILABLE');
        return $this->command('offer_transfer',$operation,$actor,[$petId,$version,$recipient],
            function () use ($actor,$petId,$version,$recipient) {
                $pet = $this->lockedKennel($actor,$petId,$version);
                self::assertTransferPolicy($pet);
                return ['pet_id'=>$petId,'version'=>$version,'recipient_uid'=>$recipient,'reason'=>'owner_transfer_offer'];
            });
    }

    public function transferOffer(int $actor, string $offer): ?array
    {
        self::assertActor($actor);
        return $this->readTransferOffer($actor,$offer,false);
    }

    private function readTransferOffer(int $recipient, string $offer, bool $lock): ?array
    {
        $table = $this->store->table('af_pets_operations');
        $suffix = $lock ? ' FOR UPDATE' : '';
        $row = $this->store->rows("SELECT actor_uid,receipt_json FROM {$table}
            WHERE operation_key=? AND command='offer_transfer' AND status='confirmed'".$suffix,[$offer])[0] ?? null;
        if (!$row) return null;
        $receipt = self::decode($row['receipt_json']);
        return $receipt['recipient_uid'] === $recipient ? $receipt + ['sender_uid'=>(int)$row['actor_uid']] : null;
    }

    public function acceptTransfer(int $actor, string $offer, string $operation): array
    {
        self::assertMutation($actor);
        return $this->command('transfer',$operation,$actor,[$offer],function () use ($actor,$offer) {
            $receipt = $this->readTransferOffer($actor,$offer,true);
            if (!$receipt) throw new RuntimeException('PETS_TRANSFER_UNAVAILABLE');
            $pet = $this->lockedKennel($receipt['sender_uid'],$receipt['pet_id'],$receipt['version']);
            self::assertTransferPolicy($pet);
            $table = $this->store->table('af_pets_instances');
            $this->store->execute("UPDATE {$table} SET owner_uid=?,hp_units=?,recovery_at=?,version=version+1
                WHERE pet_id=? AND version=?",[$actor,$pet['hp_units'],$pet['recovery_at'],$receipt['pet_id'],$receipt['version']]);
            return ['pet_id'=>$receipt['pet_id'],'version'=>$receipt['version']+1,'previous_uid'=>$receipt['sender_uid'],
                'owner_uid'=>$actor,'source_event'=>$offer,'reason'=>'agreed_owner_transfer'];
        });
    }

    public static function transferAllowed(array $pet): bool
    {
        global $mybb;
        return !empty($mybb->settings['af_advancedpets_transfers_enabled']) && ($pet['life_state'] ?? '') === 'alive'
            && ($pet['phase'] ?? 'kennel') === 'kennel' && ($pet['species']['rules']['transfer_allowed'] ?? false) === true;
    }

    private static function assertTransferPolicy(array $pet): void
    {
        $pet['species'] = self::decode($pet['species_json']);
        if (!self::transferAllowed($pet)) throw new RuntimeException('PETS_TRANSFER_UNAVAILABLE');
    }

    /** Inventory joins the existing InnoDB writer. Its receipt and HP commit together. */
    public function applyTreat(int $actor, int $petId, int $version, int $itemId, int $inventoryVersion, string $definitionFingerprint, string $operation): array
    {
        global $db;
        self::assertMutation($actor);
        if (!af_pets_treats_enabled() || $itemId < 1 || $inventoryVersion < 1 || !af_is_addon_enabled('advancedinventory')
            || !af_is_addon_enabled('knowledgebase')) throw new RuntimeException('PETS_TREAT_UNAVAILABLE');
        require_once AF_ADDONS.'advancedinventory/advancedinventory.php';
        require_once AF_ADDONS.'advancedinventory/modules/WriterBoundary.php';
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        return af_advinv_writer()->run([$actor], fn(): array => $this->writeCommand('treat',$operation,$actor,
            [$petId,$version,$itemId,$inventoryVersion,$definitionFingerprint],
            function () use ($db,$actor,$petId,$version,$itemId,$inventoryVersion,$definitionFingerprint,$operation) {
                $pet = $this->lockedKennel($actor,$petId,$version);
                $species = self::decode($pet['species_json']);
                if (!preg_match('/^1\.[0-9]+$/D', $species['definition_version']['declared_version'] ?? '')
                    || $pet['life_state'] !== 'alive') throw new RuntimeException('PETS_TREAT_UNAVAILABLE');
                $maxUnits = (int)$pet['max_hp'] * self::RECOVERY_SECONDS;
                if ($pet['hp_units'] >= $maxUnits) throw new RuntimeException('PETS_TREAT_FULL_HP');

                $protocol = new AF_ADVINV_OwnerProtocol($db);
                $item = af_inv_get_item_for_owner($actor,$itemId);
                $key = (string)($item['kb_key'] ?? '');
                $treat = ($item['kb_type'] ?? '') === 'arpg_item' && ($item['subtype'] ?? '') === 'consumable'
                    ? af_kb_pet_treat($key) : null;
                if (!$treat || !hash_equals($treat['definition_version']['fingerprint'],$definitionFingerprint) || (!empty($treat['species']) && !in_array($pet['species_key'],$treat['species'],true))) {
                    throw new RuntimeException('PETS_TREAT_UNAVAILABLE');
                }

                $key = 'inventory:pets:'.self::fingerprint([$operation]);
                $reserve = $protocol->participate('reserve',self::inventoryCommand('reserve',$key.':reserve',$actor,[
                    'owner_uid'=>$actor,'item_id'=>$itemId,'qty'=>1,'session_id'=>'owner:'.$actor,
                    'expected_inventory_version'=>$inventoryVersion,
                ]))->serverReceipt();
                if ($reserve['status'] !== 'prepared') throw new RuntimeException('PETS_TREAT_INVENTORY_CHANGED');
                $reservation = $reserve['reservation'];
                $consume = $protocol->participate('consume',self::inventoryCommand('consume',$key.':consume',$actor,[
                    'reservation_id'=>$reservation['id'],'qty'=>1,'expected_version'=>$reservation['version'],
                ]))->serverReceipt();
                if ($consume['status'] !== 'committed') throw new RuntimeException('PETS_TREAT_INVENTORY_CHANGED');

                $bonus = (int)$pet['max_hp'] * min(self::RECOVERY_SECONDS,$treat['recovery_seconds']);
                $hp = min($maxUnits,$pet['hp_units']+$bonus);
                $table = $this->store->table('af_pets_instances');
                $this->store->execute("UPDATE {$table} SET hp_units=?,recovery_at=?,version=version+1
                    WHERE pet_id=? AND version=?",[$hp,$pet['recovery_at'],$petId,$version]);
                return ['pet_id'=>$petId,'version'=>$version+1,'reason'=>'kennel_treat','hp'=>intdiv($hp,self::RECOVERY_SECONDS),
                    'definition_version'=>$treat['definition_version'],'inventory_receipt'=>$consume['operation_key'],
                    'inventory_result_hash'=>$consume['result_hash']];
            }));
    }

    private static function inventoryCommand(string $command, string $key, int $actor, array $payload): array
    {
        $request = ['schema_version'=>1,'operation'=>$command,'operation_key'=>$key,
            'actor'=>['uid'=>$actor,'authorization_ref'=>'inventory-owner-v1'],
            'scope'=>['system'=>'inventory','context_key'=>'owner:'.$actor],'payload'=>$payload];
        return $request + ['payload_hash'=>AF_ADVINV_OwnerProtocol::payloadHash($request)];
    }

    public function treatOptions(int $actor, array $pet, int $page): array
    {
        self::assertActor($actor);
        if (($pet['owner_uid'] ?? null) !== $actor || !af_pets_treats_enabled()
            || !af_is_addon_enabled('advancedinventory') || !af_is_addon_enabled('knowledgebase')) {
            return ['items'=>[],'next_page'=>null];
        }
        require_once AF_ADDONS.'advancedinventory/advancedinventory.php';
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        $page = max(1,min($page,1000));
        $size = 15;
        $result = af_inv_get_items($actor,['entity'=>'equipment','subtype'=>'consumable',
            'sheet_mode'=>'arpg','page'=>$page,'perPage'=>$size]);
        $choices = [];
        foreach ($result['items'] as $item) {
            if (($item['subtype'] ?? '') !== 'consumable' || ($item['kb_type'] ?? '') !== 'arpg_item') continue;
            $treat = af_kb_pet_treat((string)$item['kb_key']);
            if (!$treat || (!empty($treat['species']) && !in_array($pet['species']['key'],$treat['species'],true))) continue;
            $choices[] = ['item_id'=>(int)$item['id'],'label'=>(string)$item['title']];
        }
        return ['items'=>$choices,'next_page'=>$page < 1000 && $result['total'] > $page*$size ? $page+1 : null];
    }

    public function treatChoice(int $actor, int $itemId): ?array
    {
        global $db;
        self::assertActor($actor);
        if (!af_pets_treats_enabled() || !af_is_addon_enabled('advancedinventory') || !af_is_addon_enabled('knowledgebase')) return null;
        require_once AF_ADDONS.'advancedinventory/advancedinventory.php';
        require_once AF_ADDONS.'advancedinventory/modules/InventoryRead.php';
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        (new AF_ADVINV_OwnerProtocol($db))->assertStorage();
        $reader = new AF_ADVINV_InventoryRead($db);
        $version = $reader->version($actor,$actor);
        $item = af_inv_get_item_for_owner($actor,$itemId);
        if (($item['kb_type'] ?? '') !== 'arpg_item' || ($item['subtype'] ?? '') !== 'consumable') return null;
        $treat = af_kb_pet_treat((string)($item['kb_key'] ?? ''));
        if (!$treat || $version !== $reader->version($actor,$actor)) return null;
        return ['item_id'=>$itemId,'inventory_version'=>$version,'label'=>(string)($item['title'] ?? $item['kb_key']),
            'fingerprint'=>$treat['definition_version']['fingerprint'],'recovery_seconds'=>$treat['recovery_seconds']];
    }

    /** This check is advisory. The command repeats it after locking the pet. */
    public function battleAvailability(int $actor, int $petId, string $characterKey, string $encounter, int $round): ?string
    {
        $pet = $this->read($actor, $petId);
        if (!$pet || $pet['life_state'] !== 'alive' || empty($pet['species']['rules']['combat_allowed'])) {
            return 'pet_combat_unavailable';
        }
        if ($pet['phase'] !== 'kennel') return 'pet_battle_busy';
        if (!$pet['meets_hp_threshold'] || $pet['max_hp'] < 1) return 'pet_hp_below_threshold';
        return $this->battleSlotBlocker($petId, $characterKey, $encounter, $round, false);
    }

    private function battleSlotBlocker(int $petId, string $characterKey, string $encounter, int $round, bool $lock): ?string
    {
        $suffix = $lock ? ' FOR UPDATE' : '';
        $recall = $this->store->table('af_pets_recall');
        $cooldown = $this->store->rows("SELECT earliest_round FROM {$recall} WHERE pet_id=? AND encounter_id=?".$suffix,
            [$petId,$encounter])[0] ?? null;
        if ($cooldown !== null && $round < (int)$cooldown['earliest_round']) return 'pet_recall_cooldown';
        $battle = $this->store->table('af_pets_battle');
        return $this->store->rows("SELECT pet_id FROM {$battle} WHERE character_key=?".$suffix, [$characterKey])
            ? 'pet_character_slot_busy' : null;
    }

    /** Called by the ACS event writer inside its transaction. */
    public function reserveBattle(int $owner, int $petId, int $petVersion, string $operation, string $characterKey,
        string $session, string $encounter, int $round): array
    {
        $this->store->assertBattleTransaction();
        if ($owner < 1 || $round < 1 || $round > 4294967293
            || !preg_match('/^[1-9][0-9]{0,19}$/D', $characterKey)
            || !preg_match('/^[1-9][0-9]{0,19}$/D', $session)
            || !preg_match('/^[1-9][0-9]{0,19}$/D', $encounter)) {
            throw new RuntimeException('PETS_BATTLE_SCOPE_INVALID');
        }
        return $this->writeCommand('battle_reserve', $operation, $owner, [$petId,$petVersion,$characterKey,$session,$encounter,$round],
            function () use ($owner,$petId,$petVersion,$operation,$characterKey,$session,$encounter,$round) {
                $pet = $this->lockedKennel($owner,$petId,$petVersion);
                $pin = self::decode($pet['species_json']);
                $definition = self::species($pet['species_key'], $pin['definition_version']);
                $maximum = (int)$pet['max_hp'];
                $progress = self::decode($pet['progress_json']);
                if (!$definition || empty($definition['rules']['combat_allowed']) || $definition['max_hp'] !== $maximum
                    || $progress || $pet['life_state'] !== 'alive' || $maximum < 1 || $pet['hp_units']*2 < $maximum*self::RECOVERY_SECONDS) {
                    throw new RuntimeException('PETS_BATTLE_UNAVAILABLE');
                }
                $blocked = $this->battleSlotBlocker($petId,$characterKey,$encounter,$round,true);
                if ($blocked !== null) throw new RuntimeException(strtoupper($blocked));
                $snapshot = [
                    'owner_uid'=>$owner, 'species_key'=>$pet['species_key'], 'species_version'=>$pin['definition_version'],
                    'bestiary'=>$definition['rules']['bestiary'], 'eligible_round'=>$round+1, 'max_hp'=>$maximum,
                    'hp'=>intdiv($pet['hp_units'], self::RECOVERY_SECONDS), 'hp_units'=>$pet['hp_units'], 'name'=>$pet['pet_name'], 'progress'=>$progress,
                ];
                $pets = $this->store->table('af_pets_instances');
                if ($this->store->execute("UPDATE {$pets} SET hp_units=?,recovery_at=?,version=version+1 WHERE pet_id=? AND version=?",
                    [$pet['hp_units'],$pet['recovery_at'],$petId,$petVersion]) !== 1) {
                    throw new RuntimeException('PETS_VERSION_CONFLICT');
                }
                $battle = $this->store->table('af_pets_battle');
                $this->store->execute("INSERT INTO {$battle}(pet_id,character_key,session_id,encounter_id,operation_key,phase,version,snapshot_json)
                    VALUES (?,?,?,?,?,'pending',1,?)", [$petId,$characterKey,$session,$encounter,$operation,self::json($snapshot)]);
                return ['pet_id'=>$petId,'pet_version'=>$petVersion+1,'battle_version'=>1,'phase'=>'pending','snapshot'=>$snapshot];
            });
    }

    public function confirmBattle(int $owner, int $petId, int $battleVersion, string $reservation, string $operation,
        string $entity, string $event): array
    {
        $this->store->assertBattleTransaction();
        if (!preg_match('/^[1-9][0-9]{0,19}$/D', $entity) || !preg_match('/^[1-9][0-9]{0,19}$/D', $event)) {
            throw new RuntimeException('PETS_BATTLE_SCOPE_INVALID');
        }
        return $this->writeCommand('battle_confirm',$operation,$owner,[$petId,$battleVersion,$reservation,$entity,$event],
            function () use ($owner,$petId,$battleVersion,$reservation,$entity,$event) {
                [, $row, $snapshot] = $this->lockedBattle($owner,$petId,$battleVersion,$reservation);
                if ($row['phase'] !== 'pending' || isset($snapshot['entity_id'])) throw new RuntimeException('PETS_BATTLE_TRANSITION_INVALID');
                $snapshot['entity_id'] = $entity;
                $snapshot['summon_event'] = $event;
                return $this->updateBattle($petId,$battleVersion,'pending',$snapshot);
            });
    }

    public function activateBattle(int $owner, int $petId, int $battleVersion, string $reservation, string $operation,
        string $entity, int $round): array
    {
        $this->store->assertBattleTransaction();
        return $this->writeCommand('battle_activate',$operation,$owner,[$petId,$battleVersion,$reservation,$entity,$round],
            function () use ($owner,$petId,$battleVersion,$reservation,$entity,$round) {
                [, $row, $snapshot] = $this->lockedBattle($owner,$petId,$battleVersion,$reservation);
                if ($row['phase'] !== 'pending' || ($snapshot['entity_id'] ?? null) !== $entity
                    || empty($snapshot['summon_event']) || ($snapshot['eligible_round'] ?? PHP_INT_MAX) > $round) {
                    throw new RuntimeException('PETS_BATTLE_TRANSITION_INVALID');
                }
                $snapshot['active_round'] = $round;
                return $this->updateBattle($petId,$battleVersion,'active',$snapshot);
            });
    }

    public function returnBattle(int $owner, int $petId, int $battleVersion, string $reservation, string $operation,
        string $entity, int $round, int $eventTime, float $hp, bool $dead): array
    {
        $this->store->assertBattleTransaction();
        if ($round < 1 || $round > 4294967293 || $eventTime < 1 || !is_finite($hp)) {
            throw new RuntimeException('PETS_BATTLE_RESULT_INVALID');
        }
        return $this->writeCommand('battle_return',$operation,$owner,[$petId,$battleVersion,$reservation,$entity,$round,$eventTime,$hp,$dead],
            function () use ($owner,$petId,$battleVersion,$reservation,$entity,$round,$eventTime,$hp,$dead) {
                [$pet,$row,$snapshot] = $this->lockedBattle($owner,$petId,$battleVersion,$reservation);
                if (!in_array($row['phase'],['pending','active','return_pending'],true)
                    || ($snapshot['entity_id'] ?? null) !== $entity || (int)$pet['version'] >= 9007199254740991) {
                    throw new RuntimeException('PETS_BATTLE_TRANSITION_INVALID');
                }
                $units = $dead ? 0 : (int)round(max(0,min((int)$pet['max_hp'],$hp))*self::RECOVERY_SECONDS);
                $pets = $this->store->table('af_pets_instances');
                if ($this->store->execute("UPDATE {$pets} SET hp_units=?,recovery_at=?,life_state=?,version=version+1
                    WHERE pet_id=? AND version=?",[$units,$eventTime,$dead?'dead':'alive',$petId,$pet['version']]) !== 1) {
                    throw new RuntimeException('PETS_VERSION_CONFLICT');
                }
                $earliest = $round+2;
                $recall = $this->store->table('af_pets_recall');
                $this->store->execute("INSERT INTO {$recall}(pet_id,encounter_id,earliest_round) VALUES (?,?,?)
                    ON DUPLICATE KEY UPDATE earliest_round=GREATEST(earliest_round,?)", [$petId,$row['encounter_id'],$earliest,$earliest]);
                $battle = $this->store->table('af_pets_battle');
                if ($this->store->execute("DELETE FROM {$battle} WHERE pet_id=? AND version=?",[$petId,$battleVersion]) !== 1) {
                    throw new RuntimeException('PETS_BATTLE_VERSION_CONFLICT');
                }
                return ['pet_id'=>$petId,'pet_version'=>(int)$pet['version']+1,'phase'=>'kennel',
                    'hp'=>intdiv($units,self::RECOVERY_SECONDS),'life_state'=>$dead?'dead':'alive','earliest_round'=>$earliest];
            });
    }

    private function lockedBattle(int $owner, int $petId, int $version, string $reservation): array
    {
        $pet = $this->instance($petId,true);
        if (!$pet || (int)$pet['owner_uid'] !== $owner) throw new RuntimeException('PETS_OWNER_REQUIRED');
        $battle = $this->store->table('af_pets_battle');
        $row = $this->store->rows("SELECT * FROM {$battle} WHERE pet_id=? FOR UPDATE",[$petId])[0] ?? null;
        if (!$row || (int)$row['version'] !== $version || $version >= 9007199254740991 || $row['operation_key'] !== $reservation) {
            throw new RuntimeException('PETS_BATTLE_VERSION_CONFLICT');
        }
        return [$pet,$row,self::decode($row['snapshot_json'])];
    }

    private function updateBattle(int $petId, int $version, string $phase, array $snapshot): array
    {
        $battle = $this->store->table('af_pets_battle');
        if ($this->store->execute("UPDATE {$battle} SET phase=?,snapshot_json=?,version=version+1 WHERE pet_id=? AND version=?",
            [$phase,self::json($snapshot),$petId,$version]) !== 1) {
            throw new RuntimeException('PETS_BATTLE_VERSION_CONFLICT');
        }
        return ['pet_id'=>$petId,'battle_version'=>$version+1,'phase'=>$phase,'snapshot'=>$snapshot];
    }

    public function lookup(int $actor, string $operation): ?array
    {
        self::assertActor($actor);
        $table = $this->store->table('af_pets_operations');
        $row = $this->store->rows("SELECT receipt_json FROM {$table} WHERE operation_key=? AND actor_uid=?",[$operation,$actor])[0] ?? null;
        return $row ? self::decode($row['receipt_json']) : null;
    }

    private function command(string $command, string $operation, int $actor, array $params, callable $apply): array
    {
        return $this->store->transaction(fn(): array => $this->writeCommand($command,$operation,$actor,$params,$apply));
    }

    private function writeCommand(string $command, string $operation, int $actor, array $params, callable $apply): array
    {
        if (!preg_match('/^[a-zA-Z0-9_.:-]{1,128}$/D',$operation)) throw new RuntimeException('PETS_OPERATION_INVALID');
        $fp = self::fingerprint([$command,$actor,$params]);
        $table = $this->store->table('af_pets_operations');
        // Acquiring the operation row first serializes retries even before a pet exists.
        $this->store->execute("INSERT INTO {$table}(operation_key,command,fingerprint,actor_uid,status,created_at)
            VALUES (?,?,?,?,'pending',?) ON DUPLICATE KEY UPDATE operation_key=operation_key",
            [$operation,$command,$fp,$actor,time()]);
        $row = $this->store->rows("SELECT fingerprint,receipt_json FROM {$table} WHERE operation_key=? FOR UPDATE",[$operation])[0];
        if ($row['fingerprint'] !== $fp) throw new RuntimeException('PETS_OPERATION_CONFLICT');
        if ($row['receipt_json'] !== null) return self::decode($row['receipt_json']);
        $result = $apply() + ['operation_key'=>$operation,'status'=>'confirmed'];
        $this->store->execute("UPDATE {$table} SET pet_id=?,status=?,receipt_json=? WHERE operation_key=?",
            [$result['pet_id'],$result['status'],self::json($result),$operation]);
        return $result;
    }

    private function instance(int $petId, bool $lock = false): ?array
    {
        if ($petId < 1) return null;
        $pets = $this->store->table('af_pets_instances');
        if ($lock) return $this->store->rows("SELECT * FROM {$pets} WHERE pet_id=? FOR UPDATE",[$petId])[0] ?? null;
        $battle = $this->store->table('af_pets_battle');
        return $this->store->rows("SELECT p.*,b.phase,b.character_key FROM {$pets} p LEFT JOIN {$battle} b ON p.pet_id=b.pet_id WHERE p.pet_id=?",[$petId])[0] ?? null;
    }

    private function lockedKennel(int $actor, int $petId, int $version): array
    {
        $pet = $this->instance($petId,true);
        if (!$pet || (int)$pet['owner_uid'] !== $actor) throw new RuntimeException('PETS_OWNER_REQUIRED');
        if ((int)$pet['version'] !== $version || $version >= 9007199254740991) throw new RuntimeException('PETS_VERSION_CONFLICT');
        $battle = $this->store->table('af_pets_battle');
        if ($this->store->rows("SELECT phase FROM {$battle} WHERE pet_id=? FOR UPDATE",[$petId])) throw new RuntimeException('PETS_BATTLE_BUSY');
        return $this->materialized($pet,time());
    }

    private function materialized(array $pet, int $at): array
    {
        $maximum = (int)$pet['max_hp'];
        $anchor = (int)$pet['recovery_at'];
        $units = (int)$pet['hp_units'];
        if ($pet['life_state'] === 'alive' && empty($pet['phase'])) {
            $elapsed = min(self::RECOVERY_SECONDS,max(0,$at-$anchor));
            $units = min($maximum*self::RECOVERY_SECONDS,$units+$maximum*$elapsed);
            $anchor = max($anchor,$at);
        }
        $pet['hp_units'] = $units;
        $pet['recovery_at'] = $anchor;
        return $pet;
    }

    private function project(array $pet): array
    {
        $current = $this->materialized($pet,time());
        $maximum = (int)$pet['max_hp'];
        $seconds = $maximum > 0 && $pet['life_state'] === 'alive' && empty($pet['phase'])
            ? intdiv(max(0,$maximum*self::RECOVERY_SECONDS-$current['hp_units'])+$maximum-1,$maximum) : null;
        return [
            'pet_id'=>(int)$pet['pet_id'],'owner_uid'=>(int)$pet['owner_uid'],'name'=>$pet['pet_name'],
            'species'=>self::decode($pet['species_json']),'version'=>(int)$pet['version'],
            'hp'=>intdiv($current['hp_units'], self::RECOVERY_SECONDS),'max_hp'=>$maximum,'recovery_seconds'=>$seconds,
            'life_state'=>$pet['life_state'],'phase'=>$pet['phase'] ?? 'kennel',
            'character_key'=>$pet['character_key'] ?? null,
            'progress'=>self::decode($pet['progress_json']),
            'meets_hp_threshold'=>$current['hp_units']*2 >= (int)$pet['max_hp']*self::RECOVERY_SECONDS,
            'source_system'=>$pet['source_system'],'created_at'=>(int)$pet['created_at'],
        ];
    }

    public static function species(string $key, ?array $exactVersion = null): ?array
    {
        if (!af_is_addon_enabled('knowledgebase')) return null;
        require_once AF_ADDONS.'knowledgebase/knowledgebase.php';
        return af_kb_pet_definition($key, $exactVersion);
    }

    private static function assertActor(int $actor): void
    {
        global $mybb;
        if ($actor < 1 || $actor !== (int)($mybb->user['uid'] ?? 0) || !empty($mybb->usergroup['isbannedgroup'])
            || empty($mybb->usergroup['canview'])) {
            throw new RuntimeException('PETS_OWNER_REQUIRED');
        }
    }

    private static function assertMutation(int $actor): void
    {
        global $mybb;
        self::assertActor($actor);
        if ($mybb->request_method !== 'post' || !verify_post_check($mybb->get_input('my_post_key'),true)) {
            throw new RuntimeException('PETS_CSRF_REQUIRED');
        }
    }

    private static function assertAdmin(): void
    {
        global $mybb;
        $uid = (int)($mybb->user['uid'] ?? 0);
        if (!defined('IN_ADMINCP') || $uid < 1 || empty($mybb->usergroup['cancp'])
            || !function_exists('is_super_admin') || !is_super_admin($uid)) throw new RuntimeException('PETS_ADMIN_REQUIRED');
    }

    private static function decode(string $json): array
    {
        return json_decode($json,true,64,JSON_THROW_ON_ERROR);
    }

    private static function json(array $data): string
    {
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    private static function fingerprint(array $data): string
    {
        return hash('sha256',self::json($data));
    }
}
