<?php
if (!defined('IN_MYBB')) die('No direct access');

final class AF_Fastnews_Header_Block_Error extends RuntimeException
{
    public function __construct(public readonly string $blockId, Throwable $cause)
    {
        parent::__construct('Failed to render FastNews block '.$blockId, 0, $cause);
    }
}

/** Use the AF runtime error-log convention. Keep exceptions out of page markup. */
function af_fastnews_header_diagnostic(string $stage, Throwable $error, array $context = []): string
{
    $id = bin2hex(random_bytes(8));
    if ($error instanceof AF_Fastnews_Header_Block_Error && $error->getPrevious() !== null) {
        $context['block_id'] = $error->blockId;
        $error = $error->getPrevious();
    }
    $message = (string)preg_replace('~\b(password|passwd|pwd)\s*[=:]\s*[^\s;,]+~i', '$1=[redacted]', $error->getMessage());
    $entry = [
        'error_id'=>$id, 'stage'=>$stage, 'exception'=>get_class($error),
        'message'=>substr($message, 0, 1000), 'file'=>$error->getFile(), 'line'=>$error->getLine(),
        'context'=>$context,
    ];
    error_log('[AF FastNews header] '.json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $id;
}
