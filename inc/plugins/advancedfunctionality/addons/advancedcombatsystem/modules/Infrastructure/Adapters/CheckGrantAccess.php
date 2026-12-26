<?php
if (!defined('IN_MYBB')) { die('No direct access'); }

require_once __DIR__.'/../../../../advancedinventory/modules/OwnerProtocol.php';

final class AF_ACS_CheckGrantAccess implements AF_ADVINV_ExactPropertyAccess
{
    public function __construct(private AF_ACS_SessionAccess $access,private array $expected) {}

    public function uid(): int { return (int)$this->access->uid(); }

    public function authorizePropertyIntent(array $request): void
    {
        if (($request['operation']??null)==='lookup') {
            if ($request['actor']===$this->expected['actor'] && $request['scope']===$this->expected['scope']
                && $request['payload']['target_operation_key']===$this->expected['operation_key']) return;
        } elseif (AF_ADVINV_OwnerProtocol::canonical($request)===AF_ADVINV_OwnerProtocol::canonical($this->expected)) {
            return;
        }
        throw new RuntimeException('INV_CHECK_GRANT_NOT_AUTHORIZED');
    }

    public function authorize(string $operation,int $ownerUid,array $scope,string $authorizationRef,bool $mutation): void
    {
        if ($ownerUid!==$this->uid() || $ownerUid!==$this->expected['payload']['recipient_uid']
            || $authorizationRef!==$this->expected['actor']['authorization_ref'] || $scope!==$this->expected['scope']
            || ($mutation?$operation!=='grant':$operation!=='lookup')) {
            throw new RuntimeException('INV_CHECK_GRANT_NOT_AUTHORIZED');
        }
        if ($mutation) $this->access->csrf();
    }
}
