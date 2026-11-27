<?php

declare(strict_types=1);

namespace YtdPhp\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use YtdPhp\Runtime\RuntimeBootstrap;
use YtdPhp\Shared\ConsoleLogger;
use YtdPhp\Download\DownloaderService;
use YtdPhp\Shared\InputPrompter;
use YtdPhp\Download\YtDlp\YtDlpClient;
use YtdPhp\Tests\Support\FakeDownloaderBinaries;

final class DownloaderServiceTest extends TestCase
{
    public function testDownloadVideoReplacesSpacesWithUnderscoresInOutputFilename(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mkv');
            self::assertFalse(\file_exists($downloadDir . '/My Cool Video.mkv'));
            self::assertFileExists($root . '/last-info-json.txt');

            $infoJsonPath = trim((string) \file_get_contents($root . '/last-info-json.txt'));
            self::assertNotSame('', $infoJsonPath);
            self::assertFalse(\file_exists($infoJsonPath));
            self::assertStringContainsString('⏱️ Время работы:', $logs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadAudioOmitsVideoResolutionFromOutputFilename(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_audio_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'bestaudio', new \YtdPhp\Download\DownloadOptions());
            $downloadArgs = \json_decode((string) \file_get_contents($root . '/last-download-args.json'), true);

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video.opus');
            self::assertFileDoesNotExist($downloadDir . '/My_Cool_Video_1080p.opus');
            self::assertIsArray($downloadArgs);
            self::assertSame('bestaudio/best', $downloadArgs[array_search('-f', $downloadArgs, true) + 1]);
            self::assertContains('--extract-audio', $downloadArgs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoUsesTerminalLinkSafeOutputFilename(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_link_safe_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        $scriptSource = \str_replace(
            "'title' => 'My Cool Video'",
            "'title' => ' 100% [Real] Video： Test? '",
            FakeDownloaderBinaries::ytDlp(),
        );
        \file_put_contents($scriptPath, $scriptSource);
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();
            $expectedFile = $downloadDir . '/100_Real_Video_Test_1080p.mkv';

            self::assertSame('completed', $result->status);
            self::assertFileExists($expectedFile);
            self::assertStringContainsString('📄 Файл: ' . $expectedFile, $logs);
            self::assertFalse(\file_exists($downloadDir . '/ 100% [Real] Video： Test? .mkv'));
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoLogsExistingOutputPathWhenOverwriteIsDeclined(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_skip_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $existingFile = $downloadDir . '/My_Cool_Video_1080p.mkv';
        \file_put_contents($existingFile, 'video-bytes');

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $prompter->setReader(static fn(): string => '');
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();

            self::assertSame('skipped', $result->status);
            self::assertStringContainsString('📄 Файл: ' . $existingFile, $logs);
            self::assertStringContainsString('📂 Каталог: ' . $downloadDir, $logs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoEnablesLineBufferedProgressWhenRequestedByEnvironment(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_progress_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');
        $previousProgressNewline = \getenv('YTD_PROGRESS_NEWLINE');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);
        putenv('YTD_PROGRESS_NEWLINE=1');

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $logger = new ConsoleLogger();
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $lastDownloadArgs = \json_decode((string) \file_get_contents($root . '/last-download-args.json'), true);

            self::assertSame('completed', $result->status);
            self::assertIsArray($lastDownloadArgs);
            self::assertContains('--newline', $lastDownloadArgs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }

            if ($previousProgressNewline === false) {
                putenv('YTD_PROGRESS_NEWLINE');
            } else {
                putenv('YTD_PROGRESS_NEWLINE=' . $previousProgressNewline);
            }
        }
    }

    public function testDownloadVideoAllowsManualDirectoryAndProgressOverrides(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_manual_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads-default';
        $customDir = $root . '/downloads-custom';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');
        $previousProgressNewline = \getenv('YTD_PROGRESS_NEWLINE');
        $previousProgressDelta = \getenv('YTD_PROGRESS_DELTA');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);
        putenv('YTD_PROGRESS_NEWLINE');
        putenv('YTD_PROGRESS_DELTA');

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $logger = new ConsoleLogger();
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo(
                'https://example.com/video',
                'best',
                new \YtdPhp\Download\DownloadOptions(
                    outputFormat: 'mkv',
                    concurrentFragments: 11,
                    downloadDir: $customDir,
                    progressNewline: true,
                    progressDelta: '1.75',
                ),
            );
            $lastDownloadArgs = \json_decode((string) \file_get_contents($root . '/last-download-args.json'), true);

            self::assertSame('completed', $result->status);
            self::assertFileExists($customDir . '/My_Cool_Video_1080p.mkv');
            self::assertIsArray($lastDownloadArgs);
            self::assertContains('--newline', $lastDownloadArgs);
            self::assertSame('11', $lastDownloadArgs[array_search('--concurrent-fragments', $lastDownloadArgs, true) + 1]);
            self::assertSame('1.75', $lastDownloadArgs[array_search('--progress-delta', $lastDownloadArgs, true) + 1]);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }

            if ($previousProgressNewline === false) {
                putenv('YTD_PROGRESS_NEWLINE');
            } else {
                putenv('YTD_PROGRESS_NEWLINE=' . $previousProgressNewline);
            }

            if ($previousProgressDelta === false) {
                putenv('YTD_PROGRESS_DELTA');
            } else {
                putenv('YTD_PROGRESS_DELTA=' . $previousProgressDelta);
            }
        }
    }

    public function testDownloadVideoRendersProgressBarForMainMode(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_main_progress_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlp());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();

            self::assertSame('completed', $result->status);
            self::assertStringContainsString("\033[38;5;67m│ ◈ DOWNLOAD", $logs);
            self::assertStringContainsString('◈ DOWNLOAD  ⟦▰▰▰▰▰▰▰▰▰▰▰▰▰▱', $logs);
            self::assertStringContainsString('50.0%  10.00MiB · 2.00MiB/s · ETA 00:05', $logs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoRetriesHttp403WithFallback(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_retry_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        $scriptPath = $binDir . '/yt-dlp';
        \file_put_contents($scriptPath, FakeDownloaderBinaries::ytDlpWithTransient403());
        \chmod($scriptPath, 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideo('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();
            $lastDownloadArgs = \json_decode((string) \file_get_contents($root . '/last-download-args-2.json'), true);

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mkv');
            self::assertFalse(\file_exists($downloadDir . '/My_Cool_Video_1080p.mkv.part'));
            self::assertSame('2', trim((string) \file_get_contents($root . '/download-attempts.txt')));
            self::assertIsArray($lastDownloadArgs);
            self::assertContains('--continue', $lastDownloadArgs);
            self::assertContains('vcodec:vp9,res,fps', $lastDownloadArgs);
            self::assertStringContainsString('повторяю попытку в кодеке VP9', $logs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoFastDownloadsSeparateStreamsAndMergesWithFfmpeg(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_fast_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        \file_put_contents($binDir . '/yt-dlp', FakeDownloaderBinaries::fastYtDlp());
        \chmod($binDir . '/yt-dlp', 0777);
        \file_put_contents($binDir . '/ffmpeg', FakeDownloaderBinaries::ffmpeg());
        \chmod($binDir . '/ffmpeg', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideoFast(
                'https://example.com/video',
                'best',
                new \YtdPhp\Download\DownloadOptions(
                    outputFormat: 'mp4',
                    concurrentFragments: 6,
                ),
            );
            $logs = $output->fetch();

            $videoArgs = \json_decode((string) \file_get_contents($root . '/stream-137-args.json'), true);
            $audioArgs = \json_decode((string) \file_get_contents($root . '/stream-251-args.json'), true);
            $ffmpegArgs = \json_decode((string) \file_get_contents($root . '/last-ffmpeg-args.json'), true);

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mp4');
            self::assertStringContainsString('⏱️ Время работы:', $logs);
            self::assertIsArray($videoArgs);
            self::assertIsArray($audioArgs);
            self::assertIsArray($ffmpegArgs);
            self::assertContains('-hide_banner', $ffmpegArgs);
            self::assertSame('error', $ffmpegArgs[array_search('-loglevel', $ffmpegArgs, true) + 1]);
            self::assertSame('137', $videoArgs[array_search('-f', $videoArgs, true) + 1]);
            self::assertSame('251', $audioArgs[array_search('-f', $audioArgs, true) + 1]);
            self::assertSame('https://example.com/video', $videoArgs[array_key_last($videoArgs)]);
            self::assertSame('https://example.com/video', $audioArgs[array_key_last($audioArgs)]);
            self::assertContains('--newline', $videoArgs);
            self::assertContains('--continue', $videoArgs);
            self::assertContains('--continue', $audioArgs);
            self::assertSame('6', $videoArgs[array_search('--concurrent-fragments', $videoArgs, true) + 1]);
            self::assertNotContains('--load-info-json', $videoArgs);
            self::assertNotContains('--load-info-json', $audioArgs);
            self::assertNotContains('--extract-audio', $audioArgs);
            self::assertNotContains('--merge-output-format', $videoArgs);
            self::assertContains('-map', $ffmpegArgs);
            self::assertSame($downloadDir . '/My_Cool_Video_1080p.mp4', $ffmpegArgs[array_key_last($ffmpegArgs)]);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoFhdAfterFastDownloadUsesDifferentSelectedOutputPath(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_fast_then_fhd_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        \file_put_contents($binDir . '/yt-dlp', FakeDownloaderBinaries::fastYtDlp());
        \chmod($binDir . '/yt-dlp', 0777);
        \file_put_contents($binDir . '/ffmpeg', FakeDownloaderBinaries::ffmpeg());
        \chmod($binDir . '/ffmpeg', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');
        $previousFast4k = \getenv('YTD_TEST_FAST_4K');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);
        putenv('YTD_TEST_FAST_4K=1');

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $logger = new ConsoleLogger(new BufferedOutput());
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, new InputPrompter());
            $options = new \YtdPhp\Download\DownloadOptions(
                outputFormat: 'mp4',
                downloadDir: $downloadDir,
            );

            $fastResult = $service->downloadVideoFast(
                'https://www.youtube.com/watch?v=quality-switch',
                'best',
                $options,
            );
            $fhdResult = $service->downloadVideo(
                'https://www.youtube.com/watch?v=quality-switch',
                'fhd',
                $options,
            );

            self::assertSame('completed', $fastResult->status);
            self::assertSame('completed', $fhdResult->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_2160p.mp4');
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mp4');
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }

            if ($previousFast4k === false) {
                putenv('YTD_TEST_FAST_4K');
            } else {
                putenv('YTD_TEST_FAST_4K=' . $previousFast4k);
            }
        }
    }

    public function testDownloadVideoFastRetriesHttp403StreamsWithResume(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_fast_retry_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        \file_put_contents($binDir . '/yt-dlp', FakeDownloaderBinaries::fastYtDlpWithTransientVideo403());
        \chmod($binDir . '/yt-dlp', 0777);
        \file_put_contents($binDir . '/ffmpeg', FakeDownloaderBinaries::ffmpeg());
        \chmod($binDir . '/ffmpeg', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideoFast('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mkv');
            self::assertSame('2', trim((string) \file_get_contents($root . '/stream-137-attempts.txt')));
            self::assertSame('1', trim((string) \file_get_contents($root . '/stream-140-attempts.txt')));
            self::assertFileExists($root . '/video-resume-seen.txt');
            self::assertStringContainsString('повторяю попытку 2/3 с докачкой', $logs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoFastFallsBackToNormalDownloadWhenSeparateStreamsAreUnavailable(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_fast_fallback_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        \file_put_contents($binDir . '/yt-dlp', FakeDownloaderBinaries::ytDlp());
        \chmod($binDir . '/yt-dlp', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $output = new BufferedOutput();
            $logger = new ConsoleLogger($output);
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideoFast('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());
            $logs = $output->fetch();

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/My_Cool_Video_1080p.mkv');
            self::assertStringContainsString('Не удалось подобрать отдельные video/audio потоки', $logs);
            self::assertSame(1, \substr_count($logs, '⏱️ Время работы:'));
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoFastFailsWhenFfmpegMergeFails(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_fast_ffmpeg_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);

        \file_put_contents($binDir . '/yt-dlp', FakeDownloaderBinaries::fastYtDlp());
        \chmod($binDir . '/yt-dlp', 0777);
        \file_put_contents($binDir . '/ffmpeg', FakeDownloaderBinaries::failingFfmpeg());
        \chmod($binDir . '/ffmpeg', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');

        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $logger = new ConsoleLogger();
            $prompter = new InputPrompter();
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, $prompter);

            $result = $service->downloadVideoFast('https://example.com/video', 'best', new \YtdPhp\Download\DownloadOptions());

            self::assertSame('failed', $result->status);
            self::assertFalse(\file_exists($downloadDir . '/My_Cool_Video_1080p.mkv'));
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }

    public function testDownloadVideoPropagatesNoCookiesAfterMetadataFormatFallback(): void
    {
        $root = \sys_get_temp_dir() . '/ytd_php_downloader_meta_fallback_' . uniqid();
        $binDir = $root . '/bin';
        $downloadDir = $root . '/downloads';
        $cookiesFile = $root . '/cookies.txt';
        \mkdir($binDir, 0777, true);
        \mkdir($downloadDir, 0777, true);
        \file_put_contents($cookiesFile, "# Netscape HTTP Cookie File\n");

        $fakeScript = <<<'PHP'
#!/usr/bin/env php
<?php
$args = isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? $_SERVER['argv'] : [];
array_shift($args);

if (in_array('--dump-json', $args, true)) {
    if (in_array('--cookies', $args, true)) {
        fwrite(STDERR, "ERROR: [youtube] zMK7Y0VCd1A: Requested format is not available\n");
        exit(1);
    }
    fwrite(STDOUT, json_encode([
        'title' => 'Fallback Video',
        'id' => 'zMK7Y0VCd1A',
        'ext' => 'mp4',
        'resolution' => '1080p',
    ]) . PHP_EOL);
    exit(0);
}

$outputPath = '';
foreach ($args as $index => $arg) {
    if ($arg === '-o' && isset($args[$index + 1])) {
        $outputPath = str_replace(
            ['%(title)s', '%(id)s', '%(ext)s', '%(resolution)s'],
            ['Fallback Video', 'zMK7Y0VCd1A', 'mp4', '1080p'],
            $args[$index + 1],
        );
        break;
    }
}

if (in_array('--get-filename', $args, true)) {
    fwrite(STDOUT, $outputPath . PHP_EOL);
    exit(0);
}

file_put_contents(dirname(__DIR__) . '/last-download-args.json', json_encode($args));
file_put_contents($outputPath, 'video-bytes');
exit(0);
PHP;

        \file_put_contents($binDir . '/yt-dlp', $fakeScript);
        \chmod($binDir . '/yt-dlp', 0777);

        $previousPath = \getenv('PATH');
        $previousDownloadDir = \getenv('DOWNLOAD_DIR_GENERAL');
        putenv('PATH=' . $binDir . PATH_SEPARATOR . ($previousPath !== false ? $previousPath : ''));
        putenv('DOWNLOAD_DIR_GENERAL=' . $downloadDir);

        try {
            $bootstrap = new RuntimeBootstrap(\getcwd() ?: null);
            $logger = new ConsoleLogger(new BufferedOutput());
            $client = new YtDlpClient($logger);
            $service = new DownloaderService($client, $bootstrap, $logger, new InputPrompter());

            $result = $service->downloadVideo(
                'https://www.youtube.com/watch?v=zMK7Y0VCd1A',
                'best',
                new \YtdPhp\Download\DownloadOptions(downloadDir: $downloadDir, cookiesFile: $cookiesFile),
            );
            $downloadArgs = \json_decode((string) \file_get_contents($root . '/last-download-args.json'), true);

            self::assertSame('completed', $result->status);
            self::assertFileExists($downloadDir . '/Fallback_Video_1080p.mp4');
            self::assertIsArray($downloadArgs);
            self::assertContains('--no-cookies', $downloadArgs);
            self::assertNotContains('--cookies', $downloadArgs);
        } finally {
            if ($previousPath === false) {
                putenv('PATH');
            } else {
                putenv('PATH=' . $previousPath);
            }

            if ($previousDownloadDir === false) {
                putenv('DOWNLOAD_DIR_GENERAL');
            } else {
                putenv('DOWNLOAD_DIR_GENERAL=' . $previousDownloadDir);
            }
        }
    }
}
