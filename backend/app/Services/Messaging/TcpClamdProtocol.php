<?php

namespace App\Services\Messaging;

use Throwable;

/** Minimal clamd zVERSION + zINSTREAM client. Socket errors never produce CLEAN. */
final class TcpClamdProtocol implements ClamdProtocol
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $connectTimeoutSeconds,
        private readonly float $readTimeoutSeconds,
        private readonly int $maxStreamBytes,
        private readonly int $chunkBytes = 8192,
    ) {
        if (
            trim($host) === ''
            || str_contains($host, "\0")
            || str_contains($host, "\n")
            || str_contains($host, "\r")
            || $port < 1
            || $port > 65535
            || $connectTimeoutSeconds <= 0
            || $readTimeoutSeconds <= 0
            || $maxStreamBytes < 1
            || $chunkBytes < 1
            || $chunkBytes > 65536
        ) {
            throw new \InvalidArgumentException('Invalid clamd connection or stream configuration.');
        }
    }

    /** @param resource $stream */
    public function scanStream($stream): ClamdScanResponse
    {
        if (! is_resource($stream)) {
            throw new ClamdProtocolException('source_stream_invalid');
        }

        $socket = $this->connect();
        $scannerVersion = null;
        $scannedSha256 = null;

        try {
            $this->setReadTimeout($socket);
            $this->writeAll($socket, "zVERSION\0", 'scanner_version_unavailable');
            $scannerVersion = $this->readResponse($socket, 128, 'scanner_version_unavailable');
            if (! preg_match('/^ClamAV [A-Za-z0-9 .:\/_-]{1,120}$/D', $scannerVersion)) {
                throw new ClamdProtocolException('scanner_version_invalid');
            }

            $this->setReadTimeout($socket);
            $this->writeAll($socket, "zINSTREAM\0", 'scanner_protocol_error');
            $hash = hash_init('sha256');
            $totalBytes = 0;

            while (! feof($stream)) {
                $chunk = fread($stream, $this->chunkBytes);
                if (! is_string($chunk)) {
                    throw new ClamdProtocolException('source_stream_read_failed', $scannerVersion);
                }
                if ($chunk === '') {
                    if (feof($stream)) {
                        break;
                    }
                    throw new ClamdProtocolException('source_stream_read_failed', $scannerVersion);
                }

                $totalBytes += strlen($chunk);
                if ($totalBytes > $this->maxStreamBytes) {
                    throw new ClamdProtocolException('scan_size_limit_exceeded', $scannerVersion);
                }

                hash_update($hash, $chunk);
                $this->writeAll($socket, pack('N', strlen($chunk)).$chunk, 'scanner_stream_write_failed', $scannerVersion);
            }

            $scannedSha256 = hash_final($hash);
            $this->writeAll($socket, pack('N', 0), 'scanner_stream_write_failed', $scannerVersion, $scannedSha256);
            $this->setReadTimeout($socket);
            $reply = $this->readResponse($socket, 1024, 'scanner_timeout', $scannerVersion, $scannedSha256);

            if ($reply === 'stream: OK') {
                $verdict = 'clean';
            } elseif (preg_match('/^stream: .+ FOUND$/D', $reply) === 1) {
                $verdict = 'rejected';
            } elseif (preg_match('/^stream: .+ ERROR$/D', $reply) === 1) {
                $verdict = 'error';
            } else {
                throw new ClamdProtocolException('scanner_protocol_error', $scannerVersion, $scannedSha256);
            }

            return new ClamdScanResponse($scannerVersion, $verdict, $scannedSha256);
        } catch (ClamdProtocolException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new ClamdProtocolException('scanner_protocol_error', $scannerVersion, $scannedSha256);
        } finally {
            fclose($socket);
        }
    }

    /** @return resource */
    private function connect()
    {
        $host = str_contains($this->host, ':') && ! str_starts_with($this->host, '[')
            ? '['.$this->host.']'
            : $this->host;
        $socket = @stream_socket_client(
            'tcp://'.$host.':'.$this->port,
            $errorNumber,
            $errorMessage,
            $this->connectTimeoutSeconds,
            STREAM_CLIENT_CONNECT,
        );

        if (! is_resource($socket)) {
            $timedOut = (defined('ETIMEDOUT') && $errorNumber === ETIMEDOUT)
                || str_contains(strtolower((string) $errorMessage), 'timed out');
            throw new ClamdProtocolException($timedOut ? 'scanner_timeout' : 'scanner_unavailable');
        }

        return $socket;
    }

    /** @param resource $socket */
    private function setReadTimeout($socket): void
    {
        $seconds = (int) floor($this->readTimeoutSeconds);
        $microseconds = (int) (($this->readTimeoutSeconds - $seconds) * 1_000_000);
        if (! stream_set_timeout($socket, $seconds, $microseconds)) {
            throw new ClamdProtocolException('scanner_timeout');
        }
    }

    /** @param resource $socket */
    private function writeAll(
        $socket,
        string $data,
        string $errorCode,
        ?string $scannerVersion = null,
        ?string $scannedSha256 = null,
    ): void {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = @fwrite($socket, substr($data, $offset));
            if (! is_int($written) || $written < 1) {
                $timedOut = (stream_get_meta_data($socket)['timed_out'] ?? false) === true;
                throw new ClamdProtocolException(
                    $timedOut ? 'scanner_timeout' : $errorCode,
                    $scannerVersion,
                    $scannedSha256,
                );
            }
            $offset += $written;
        }
    }

    /** @param resource $socket */
    private function readResponse(
        $socket,
        int $maximumBytes,
        string $errorCode,
        ?string $scannerVersion = null,
        ?string $scannedSha256 = null,
    ): string {
        $response = '';
        while (strlen($response) < $maximumBytes) {
            $character = @fread($socket, 1);
            if (! is_string($character) || $character === '') {
                $metadata = stream_get_meta_data($socket);
                $readError = ($metadata['timed_out'] ?? false) ? 'scanner_timeout' : $errorCode;
                throw new ClamdProtocolException($readError, $scannerVersion, $scannedSha256);
            }
            if ($character === "\0" || $character === "\n") {
                $response = rtrim($response, "\r\n\0");
                if ($response === '') {
                    throw new ClamdProtocolException($errorCode, $scannerVersion, $scannedSha256);
                }
                return $response;
            }
            $response .= $character;
        }

        throw new ClamdProtocolException('scanner_response_too_large', $scannerVersion, $scannedSha256);
    }
}
