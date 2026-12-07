<?php

if (!defined('IN_MYBB')) {
    exit;
}

final class AF_AGE_PortableProtocol
{
    public const LIMIT = 16384;
    private const MESSAGE_LIMIT = 1024;
    private const PAYLOAD_LIMIT = 8192;
    private const DEPTH_LIMIT = 32;
    private const ERRORS = [
        'INVALID_JSON' => 'Expected one valid UTF-8 JSON document within the depth limit',
        'INVALID_ENVELOPE' => 'Invalid request envelope',
        'INVALID_REQUEST_ID' => 'Missing or invalid request ID',
        'UNSUPPORTED_PROTOCOL_VERSION' => 'Unsupported protocol version',
        'UNSUPPORTED_OPERATION' => 'Operation is unavailable',
        'UNSUPPORTED_DTO_VERSION' => 'Unsupported input schema version',
        'INVALID_PAYLOAD' => 'Invalid operation payload',
        'INPUT_TOO_LARGE' => 'Input exceeds the request or payload size limit',
        'RESPONSE_TOO_LARGE' => 'Response exceeds the size limit',
        'INTERNAL_ERROR' => 'Internal engine error',
    ];

    public static function request(string $message): array
    {
        self::check(strlen($message) <= self::MESSAGE_LIMIT && preg_match('//u', $message) === 1, 'INVALID_REQUEST');
        $id = 'age-'.bin2hex(random_bytes(16));
        $payload = ['schema_version' => 1, 'input' => ['message' => $message]];
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        self::check(strlen(json_encode($payload, $flags)) <= self::PAYLOAD_LIMIT, 'INVALID_REQUEST');
        $stdin = json_encode(['protocol_version' => 1, 'request_id' => $id, 'operation' => 'diagnostics.echo',
            'payload' => $payload], $flags)."\n";
        self::check(strlen($stdin) <= self::LIMIT, 'INVALID_REQUEST');
        return ['id' => $id, 'stdin' => $stdin, 'message' => $message];
    }

    public static function response(string $command, string $bytes, array $manifest, ?array $request): array
    {
        $object = AF_AGE_ReleaseManifest::json($bytes, 'INVALID_RESPONSE', self::DEPTH_LIMIT);
        if ($command === 'execute') {
            return self::execute($object, $request);
        }
        if ($command === 'capabilities') {
            self::capabilities($object, $manifest);
        } else {
            $fields = ['product', 'engine_version', 'protocol_version', 'target', 'source_revision', 'protocol_versions'];
            $diagnostics = $command === 'diagnostics';
            $data = self::fields($object, $diagnostics
                ? [...$fields, 'dispatcher_available', 'engine_ready', 'installed_system_status', 'capabilities'] : $fields);
            self::check($data['protocol_version'] === 1 && $data['protocol_versions'] === [1], 'PROTOCOL_MISMATCH');
            self::check($data['product'] === $manifest['product'] && $data['engine_version'] === $manifest['engine_version']
                && $data['target'] === $manifest['target'] && $data['source_revision'] === $manifest['source_commit']);
            if ($diagnostics) {
                self::check(is_bool($data['dispatcher_available']) && is_bool($data['engine_ready'])
                    && $data['installed_system_status'] === 'not_verified');
                self::capabilities($data['capabilities'], $manifest);
            }
        }
        return ['status' => 'OK', 'code' => 'OK', 'delivery' => 'RESPONSE', 'data' => $object];
    }

    private static function execute(stdClass $object, array $request): array
    {
        $data = self::fields($object, ['protocol_version', 'request_id', 'result', 'error']);
        self::check($data['protocol_version'] === 1, 'PROTOCOL_MISMATCH');
        self::check($data['request_id'] === $request['id'], 'REQUEST_ID_MISMATCH');
        if ($data['result'] === null) {
            $error = self::fields($data['error'], ['code', 'message']);
            $code = $error['code'];
            self::check(is_string($code) && isset(self::ERRORS[$code]) && $error['message'] === self::ERRORS[$code]);
            return ['status' => 'ENGINE_ERROR', 'code' => $code, 'delivery' => 'RESPONSE', 'request_id' => $request['id']];
        }
        $result = self::fields($data['result'], ['schema_version', 'message', 'intents']);
        self::check($data['error'] === null && $result['schema_version'] === 1 && $result['message'] === $request['message']
            && $result['intents'] === []);
        return ['status' => 'OK', 'code' => 'OK', 'delivery' => 'RESPONSE', 'request_id' => $request['id'], 'data' => $data['result']];
    }

    private static function capabilities(mixed $object, array $manifest): void
    {
        $data = self::fields($object, ['engine_version', 'protocol_versions', 'modes', 'operations', 'limits']);
        self::check($data['protocol_versions'] === [1], 'PROTOCOL_MISMATCH');
        self::check($data['engine_version'] === $manifest['engine_version'] && $data['modes'] === ['standalone_cli']
            && is_array($data['operations']) && count($data['operations']) === 1);
        $operation = self::fields($data['operations'][0], [
            'name', 'input_schema_versions', 'output_schema_versions', 'classification', 'requires_operation_id', 'limits',
        ]);
        self::check($operation['name'] === 'diagnostics.echo' && $operation['input_schema_versions'] === [1]
            && $operation['output_schema_versions'] === [1] && $operation['classification'] === 'pure_diagnostic'
            && $operation['requires_operation_id'] === false);
        self::limits($operation['limits'], ['max_payload_bytes' => self::PAYLOAD_LIMIT, 'max_message_bytes' => self::MESSAGE_LIMIT]);
        self::limits($data['limits'], ['max_request_bytes' => self::LIMIT, 'max_response_bytes' => self::LIMIT,
            'max_request_id_bytes' => 64, 'max_operation_id_bytes' => 64, 'max_operation_name_bytes' => 64,
            'max_json_depth' => self::DEPTH_LIMIT]);
    }

    private static function limits(mixed $object, array $expected): void
    {
        $fields = self::fields($object, array_keys($expected));
        foreach ($expected as $key => $value) {
            self::check($fields[$key] === $value);
        }
    }

    private static function fields(mixed $object, array $fields): array
    {
        return AF_AGE_ReleaseManifest::fields($object, $fields, 'INVALID_RESPONSE');
    }

    private static function check(bool $ok, string $code = 'INVALID_RESPONSE'): void
    {
        if (!$ok) {
            throw new RuntimeException($code);
        }
    }
}
