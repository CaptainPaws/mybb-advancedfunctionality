<?php

if (!defined('IN_MYBB')) {
    exit;
}

trait AF_AGE_PortableProcess
{
    private const STDERR_LIMIT = 4096;
    private const TIMEOUT_NS = 3_000_000_000;

    private static function available(): bool
    {
        foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'stream_set_blocking',
            'stream_select', 'fread', 'fwrite', 'fclose', 'feof', 'hrtime', 'usleep', 'ignore_user_abort'] as $function) {
            if (!function_exists($function)) {
                return false;
            }
        }
        return true;
    }

    private static function run(string $program, string $command, string $directory, string $input): array
    {
        $deadline = hrtime(true) + self::TIMEOUT_NS;
        $process = @proc_open([$program, $command], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes, $directory, ['LANG' => 'C', 'LC_ALL' => 'C'], ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return ['code' => 'PROCESS_START_FAILED', 'started' => false, 'stopped' => true];
        }

        $stdout = '';
        $stderr = '';
        $position = 0;
        $exit = null;
        $stopped = false;
        $code = 'TRANSPORT_FAILURE';
        try {
            foreach ($pipes as $pipe) {
                if (!stream_set_blocking($pipe, false)) {
                    throw new RuntimeException('TRANSPORT_FAILURE');
                }
            }
            while (true) {
                $remaining = $deadline - hrtime(true);
                if ($remaining <= 0) {
                    throw new RuntimeException('PROCESS_TIMEOUT');
                }
                if (!$stopped) {
                    $status = proc_get_status($process);
                    $stopped = !$status['running'];
                    $exit = $stopped ? $status['exitcode'] : null;
                }
                if (isset($pipes[0]) && ($position === strlen($input) || $stopped)) {
                    if ($position !== strlen($input)) {
                        throw new RuntimeException('TRANSPORT_FAILURE');
                    }
                    self::close($pipes, 0);
                }
                if ($pipes === [] && $stopped) {
                    $code = self::exitCode($exit, $stdout, $stderr);
                    break;
                }
                $read = array_intersect_key($pipes, [1 => true, 2 => true]);
                $write = array_intersect_key($pipes, [0 => true]);
                $wait = max(1, min(50_000, intdiv($remaining, 1000)));
                if ($read === [] && $write === []) {
                    usleep($wait);
                    continue;
                }
                $except = null;
                if (@stream_select($read, $write, $except, 0, $wait) === false) {
                    throw new RuntimeException('TRANSPORT_FAILURE');
                }
                if ($write !== []) {
                    $sent = @fwrite($pipes[0], substr($input, $position, 4096));
                    if ($sent === false || ($sent === 0 && feof($pipes[0]))) {
                        throw new RuntimeException('TRANSPORT_FAILURE');
                    }
                    $position += $sent;
                }
                foreach ($read as $pipe) {
                    if ($pipe === ($pipes[1] ?? null)) {
                        self::read($pipes, 1, $stdout, AF_AGE_PortableProtocol::LIMIT);
                    } else {
                        self::read($pipes, 2, $stderr, self::STDERR_LIMIT);
                    }
                }
            }
        } catch (Throwable $error) {
            $code = in_array($error->getMessage(), ['PROCESS_TIMEOUT', 'OUTPUT_LIMIT_EXCEEDED'], true)
                ? $error->getMessage() : 'TRANSPORT_FAILURE';
        } finally {
            foreach (array_keys($pipes) as $index) {
                self::close($pipes, $index);
            }
            if (!$stopped) {
                $stopped = self::stop($process);
            }
            // On Unix explicit proc_close waits. Use it only after exit was observed.
            if ($stopped) {
                proc_close($process);
            }
        }
        return ['code' => $code, 'started' => true, 'stopped' => $stopped, 'stdout' => $stdout];
    }

    private static function read(array &$pipes, int $index, string &$output, int $limit): void
    {
        $bytes = @fread($pipes[$index], min(4096, $limit + 1 - strlen($output)));
        if ($bytes === false) {
            throw new RuntimeException('TRANSPORT_FAILURE');
        }
        $output .= $bytes;
        if (strlen($output) > $limit) {
            throw new RuntimeException('OUTPUT_LIMIT_EXCEEDED');
        }
        if (feof($pipes[$index])) {
            self::close($pipes, $index);
        }
    }

    private static function close(array &$pipes, int $index): void
    {
        fclose($pipes[$index]);
        unset($pipes[$index]);
    }

    private static function stop($process): bool
    {
        foreach ([15, 9] as $signal) {
            // Check before signalling so a reaped PID cannot be targeted.
            if (!proc_get_status($process)['running']) {
                return true;
            }
            @proc_terminate($process, $signal);
            $deadline = hrtime(true) + 150_000_000;
            do {
                if (!proc_get_status($process)['running']) {
                    return true;
                }
                usleep(10_000);
            } while (hrtime(true) < $deadline);
        }
        return false;
    }

    private static function exitCode(?int $exit, string $stdout, string $stderr): string
    {
        if ($exit === 0) {
            return 'OK';
        }
        if ($exit === 127 && $stdout === '' && preg_match('/error while loading shared libraries|version .{0,80} not found/', $stderr)) {
            return 'ABI_INCOMPATIBLE';
        }
        return 'TRANSPORT_FAILURE';
    }
}
