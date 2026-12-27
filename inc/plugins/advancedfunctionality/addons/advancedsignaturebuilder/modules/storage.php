<?php
if (!defined('IN_MYBB')) die('No direct access');
function af_asb_available(): bool {return $GLOBALS['af_asb_available']??=isset($GLOBALS['db']) && $GLOBALS['db']->table_exists('af_asb_signatures');}
function af_asb_row(int $uid): ?array {
    global $db;
    if (!af_asb_available()) return null;
    if (!array_key_exists($uid,$GLOBALS['af_asb_rows']??[])) {
        $row=$db->fetch_array($db->query('SELECT b.*,u.signature AS native_signature FROM '.TABLE_PREFIX.'af_asb_signatures b INNER JOIN '.TABLE_PREFIX."users u ON u.uid=b.uid WHERE b.uid={$uid}"));
        $GLOBALS['af_asb_rows'][$uid]=$row?:null;
    }
    return $GLOBALS['af_asb_rows'][$uid];
}
function af_asb_write(int $uid,array $fields): void {
    global $db;
    if (!af_asb_available()) throw new RuntimeException('Обновите AdvancedSignatureBuilder через ACP.');
    $fields['updated_at']=defined('TIME_NOW')?TIME_NOW:time();
    $columns=[];$values=[];$updates=[];
    foreach ($fields as $key=>$value) {
        $columns[]=$key;
        $values[]=$value===null?'NULL':"'".$db->escape_string((string)$value)."'";
        $updates[]=$key.'=VALUES('.$key.')';
    }
    if (!$db->write_query('INSERT INTO '.TABLE_PREFIX.'af_asb_signatures (uid,'.implode(',',$columns).') VALUES ('.$uid.','.implode(',',$values)
        .') ON DUPLICATE KEY UPDATE '.implode(',',$updates),true)) throw new RuntimeException('Не удалось сохранить черновик подписи.');
    unset($GLOBALS['af_asb_rows'][$uid]);
}
function af_asb_owned(?array $row,string $native): bool {return $row && !empty($row['published_json']) && !empty($row['published_hash']) && hash_equals($row['published_hash'],hash('sha256',$native));}

function af_asb_publication_revision(string $native,?array $row): string
{
    return hash('sha256',hash('sha256',$native).':'.hash('sha256',(string)($row['published_json']??'')).':'.($row['published_hash']??''));
}

function af_asb_draft_revision(?array $row): string
{
    return hash('sha256',(string)($row['draft_json']??''));
}

/** When ACP switches the feature off, carry forward stored sources without accepting submitted edits. */
function af_asb_preserve_custom(array $model,int $uid): array
{
    $row=af_asb_row($uid);
    $stored=$row['draft_json']??$row['published_json']??null;
    $fields=['custom_enabled'=>false,'custom_html'=>'','custom_css'=>''];
    if (is_string($stored)) {
        try {$fields=array_intersect_key(af_asb_seed_model(af_asb_decode($stored)),$fields);}
        catch (InvalidArgumentException $ignored) {}
    }
    return array_replace($model,$fields);
}

function af_asb_publish_snapshot(int $uid): array
{
    global $db;
    $result=$db->write_query('SELECT b.*,u.signature AS native_signature FROM '.TABLE_PREFIX.'users u LEFT JOIN '
        .TABLE_PREFIX."af_asb_signatures b ON b.uid=u.uid WHERE u.uid={$uid}",true);
    $row=$result?$db->fetch_array($result):null;
    if (!$row) throw new RuntimeException('Не удалось прочитать текущую подпись.');
    return $row;
}

function af_asb_store_publication(int $uid,array $pending,string $escapedSignature,string $updatePosts): void
{
    global $db;
    $json=json_encode($pending['model'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $snapshot=af_asb_publish_snapshot($uid);
    $previous=(string)$snapshot['native_signature'];
    if (!hash_equals($pending['revision'],af_asb_publication_revision($previous,$snapshot))) {
        throw new RuntimeException('Подпись изменилась после открытия редактора. Обновите страницу перед публикацией.');
    }
    $backup=null;
    if (!empty($snapshot['uid']) && af_asb_needs_background_republish($snapshot,$previous) && ($snapshot['background_backup']??null)===null) {
        if (!$db->field_exists('background_backup','af_asb_signatures')) throw new RuntimeException('Обновите AdvancedSignatureBuilder через ACP.');
        $backup=af_asb_background_backup($snapshot,$previous);
    }
    $table=TABLE_PREFIX.'af_asb_signatures';
    if (!$db->write_query("INSERT INTO {$table} (uid) VALUES ({$uid}) ON DUPLICATE KEY UPDATE uid=uid",true)) {
        throw new RuntimeException('Не удалось подготовить запись подписи.');
    }

    $quote=static fn($value)=>$value===null?'NULL':"'".$db->escape_string($value)."'";
    $now=defined('TIME_NOW')?TIME_NOW:time();
    $legacy=$quote($previous);
    $hash=$quote(hash('sha256',$pending['compiled']));
    $draft=hash_equals($pending['draft_revision'],af_asb_draft_revision($snapshot))
        ? 'CASE WHEN BINARY b.draft_json <=> BINARY '.$quote($snapshot['draft_json']).' THEN NULL ELSE b.draft_json END'
        : 'b.draft_json';
    $set=["u.signature='{$escapedSignature}'",'b.published_json='.$quote($json),'b.published_hash='.$hash,
        'b.legacy_backup=COALESCE(b.legacy_backup,'.$legacy.')','b.draft_json='.$draft,'b.updated_at='.$now];
    if ($backup!==null) $set[]='b.background_backup=COALESCE(b.background_backup,'.$quote($backup).')';
    $join='';
    if ($updatePosts==='enable' || $updatePosts==='disable') {
        $join=' LEFT JOIN '.TABLE_PREFIX.'posts p ON p.uid=u.uid';
        $set[]='p.includesig='.($updatePosts==='enable'?'1':'0');
    }
    // One conditional write owns both copies, including the native updateposts option.
    // Binary comparisons distinguish changes in case and trailing whitespace under MyBB collations.
    $sql='UPDATE '.TABLE_PREFIX."users u INNER JOIN {$table} b ON b.uid=u.uid".$join.' SET '.implode(', ',$set)
        ." WHERE u.uid={$uid} AND BINARY u.signature=BINARY {$legacy}"
        .' AND BINARY b.published_json <=> BINARY '.$quote($snapshot['published_json'])
        .' AND BINARY b.published_hash=BINARY '.$quote($snapshot['published_hash']??'');
    if (!$db->write_query($sql,true)) throw new RuntimeException('Не удалось сохранить подпись.');
    $affected=$db->affected_rows();
    unset($GLOBALS['af_asb_rows'][$uid]);
    $actual=af_asb_publish_snapshot($uid);
    if ((string)$actual['native_signature']!==$pending['compiled'] || $actual['published_json']!==$json
        || !af_asb_owned($actual,(string)$actual['native_signature'])
        || (!$affected && $updatePosts!=='' && af_asb_publication_revision((string)$actual['native_signature'],$actual)!==$pending['revision'])) {
        throw new RuntimeException('Подпись изменилась во время публикации. Обновите страницу и проверьте текущую версию.');
    }
}
