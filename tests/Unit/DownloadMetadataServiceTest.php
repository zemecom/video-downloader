<?php

declare(strict_types=1);

namespace YtdPhp\Tests\Unit;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use YtdPhp\Download\Metadata\DownloadMetadata;
use YtdPhp\Download\Metadata\DownloadMetadataService;
use YtdPhp\Download\Process\DownloadTemporaryStorage;
use YtdPhp\Download\YtDlp\YtDlpGateway;
use YtdPhp\Shared\ConsoleLogger;

final class DownloadMetadataServiceTest extends TestCase
{
    public function testFetchRetriesWithoutCookiesWhenFormatIsUnavailableWithCookies(): void
    {
        /** @var ArrayObject<int, list<string>> $recordedCommands */
        $recordedCommands = new ArrayObject();
        $gateway = $this->createGateway($recordedCommands, [
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDERR, "WARNING: [youtube] Skipping client \"visionos\" since it does not support cookies\nERROR: [youtube] abc: Requested format is not available\n"); exit(1);',
                ]);
                $process->run();

                return $process;
            },
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDOUT, json_encode(["id" => "abc", "title" => "Demo"])); exit(0);',
                ]);
                $process->run();

                return $process;
            },
        ]);

        $output = new BufferedOutput();
        $service = new DownloadMetadataService($gateway, new ConsoleLogger($output), new DownloadTemporaryStorage());
        $result = $service->fetch(
            videoUrl: 'https://www.youtube.com/watch?v=abc',
            proxy: null,
            insecure: false,
            cookiesFile: '/tmp/cookies.txt',
        );

        try {
            self::assertInstanceOf(DownloadMetadata::class, $result->metadata);
            self::assertTrue($result->metadata->disableCookies);
            self::assertTrue($result->metadata->forceYoutubePlayerClient);
            self::assertCount(2, $recordedCommands);
            self::assertContains('--cookies', $recordedCommands[0]);
            self::assertContains('--no-cookies', $recordedCommands[1]);
            self::assertNotContains('--cookies', $recordedCommands[1]);
            self::assertContains('youtube:player_client=tv_samsung,visionos', $recordedCommands[1]);
            self::assertStringContainsString('повторяю попытку без куков', $output->fetch());
        } finally {
            if ($result->metadata instanceof DownloadMetadata && \is_file($result->metadata->infoJsonPath)) {
                @\unlink($result->metadata->infoJsonPath);
            }
        }
    }

    public function testFetchFallsBackToDefaultPlayerClientRestoringCookiesOnBotCheck(): void
    {
        /** @var ArrayObject<int, list<string>> $recordedCommands */
        $recordedCommands = new ArrayObject();
        $gateway = $this->createGateway($recordedCommands, [
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDERR, "ERROR: [youtube] abc: Requested format is not available\n"); exit(1);',
                ]);
                $process->run();

                return $process;
            },
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDERR, "ERROR: [youtube] abc: Sign in to confirm you’re not a bot\n"); exit(1);',
                ]);
                $process->run();

                return $process;
            },
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDOUT, json_encode(["id" => "abc", "title" => "Demo"])); exit(0);',
                ]);
                $process->run();

                return $process;
            },
        ]);

        $output = new BufferedOutput();
        $service = new DownloadMetadataService($gateway, new ConsoleLogger($output), new DownloadTemporaryStorage());
        $result = $service->fetch(
            videoUrl: 'https://www.youtube.com/watch?v=abc',
            proxy: null,
            insecure: false,
            cookiesFile: '/tmp/cookies.txt',
        );

        try {
            self::assertInstanceOf(DownloadMetadata::class, $result->metadata);
            self::assertFalse($result->metadata->disableCookies);
            self::assertFalse($result->metadata->forceYoutubePlayerClient);
            self::assertCount(3, $recordedCommands);
            self::assertContains('--cookies', $recordedCommands[2]);
            self::assertNotContains('--extractor-args', $recordedCommands[2]);
            self::assertStringContainsString('стандартные клиенты yt-dlp', $output->fetch());
        } finally {
            if ($result->metadata instanceof DownloadMetadata && \is_file($result->metadata->infoJsonPath)) {
                @\unlink($result->metadata->infoJsonPath);
            }
        }
    }

    public function testFetchLogsWarningsSeparatelyAndPreservesPrimaryErrorOnFailure(): void
    {
        /** @var ArrayObject<int, list<string>> $recordedCommands */
        $recordedCommands = new ArrayObject();
        $gateway = $this->createGateway($recordedCommands, [
            static function (): Process {
                $process = new Process([
                    'php',
                    '-r',
                    'fwrite(STDERR, "WARNING: [youtube] n challenge solving failed\nERROR: [youtube] abc: Video unavailable\n"); exit(1);',
                ]);
                $process->run();

                return $process;
            },
        ]);

        $output = new BufferedOutput();
        $service = new DownloadMetadataService($gateway, new ConsoleLogger($output), new DownloadTemporaryStorage());
        $result = $service->fetch(
            videoUrl: 'https://www.youtube.com/watch?v=abc',
            proxy: null,
            insecure: false,
            cookiesFile: '/tmp/cookies.txt',
        );

        $logs = $output->fetch();

        self::assertNull($result->metadata);
        self::assertNotNull($result->failure);
        self::assertSame('failed', $result->failure->status);
        self::assertSame('ERROR: [youtube] abc: Video unavailable', $result->failure->detail);
        self::assertCount(1, $recordedCommands);
        self::assertStringContainsString('WARNING: [youtube] n challenge solving failed', $logs);
        self::assertStringContainsString('❌ Подробности: ERROR: [youtube] abc: Video unavailable', $logs);
    }

    /**
     * @param ArrayObject<int, list<string>> $recordedCommands
     * @param list<callable(): Process> $responses
     */
    private function createGateway(ArrayObject $recordedCommands, array $responses): YtDlpGateway
    {
        return new class ($recordedCommands, $responses) implements YtDlpGateway {
            private int $index = 0;

            /**
             * @param ArrayObject<int, list<string>> $recordedCommands
             * @param list<callable(): Process> $responses
             */
            public function __construct(
                private readonly ArrayObject $recordedCommands,
                private readonly array $responses,
            ) {}

            public function checkBinary(): void {}

            public function runJson(array $command): array
            {
                return [];
            }

            public function runLive(array $command, bool $passthrough = true): Process
            {
                return $this->runCaptured($command);
            }

            public function runCaptured(array $command): Process
            {
                $this->recordedCommands[] = $command;
                $factory = $this->responses[$this->index] ?? $this->responses[\array_key_last($this->responses)];
                ++$this->index;

                return $factory();
            }

            public function listFormats(string $videoUrl, ?string $proxy = null, bool $insecure = false): bool
            {
                return true;
            }

            public function getExpectedFilename(
                ?string $videoUrl,
                string $formatCode,
                string $outputPath,
                ?string $proxy = null,
                bool $insecure = false,
                ?string $infoJsonPath = null,
                string $outputFormat = 'mkv',
                bool $allow4k = false,
            ): ?string {
                return null;
            }

            public function getProcessErrorDetail(ProcessFailedException|Process $processOrException, string $fallback = 'command_failed'): string
            {
                $process = $processOrException instanceof ProcessFailedException
                    ? $processOrException->getProcess()
                    : $processOrException;

                $stderr = \trim($process->getErrorOutput());

                return $stderr !== '' ? $stderr : $fallback;
            }
        };
    }
}
