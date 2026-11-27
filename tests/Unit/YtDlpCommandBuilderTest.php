<?php

declare(strict_types=1);

namespace YtdPhp\Tests\Unit;

use PHPUnit\Framework\TestCase;
use YtdPhp\Download\YtDlp\YtDlpCommandBuilder;

final class YtDlpCommandBuilderTest extends TestCase
{
    public function testBuildForMetadataUsesNoPlaylistAndDumpJson(): void
    {
        $builder = new YtDlpCommandBuilder('https://youtube.com/watch?v=123');
        $command = $builder->setProxy('--proxy=http://local:8080')->setInsecure(true)->buildForMetadata();

        self::assertContains('--dump-json', $command);
        self::assertContains('--no-playlist', $command);
        self::assertContains('--proxy=http://local:8080', $command);
        self::assertContains('--no-check-certificate', $command);
    }

    public function testBuildForDownloadUsesMergedBestQualityByDefault(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4');

        self::assertSame('bestvideo+bestaudio/best', $command[array_search('-f', $command, true) + 1]);
        self::assertContains('mp4', $command);
        self::assertNotContains('--newline', $command);
        self::assertContains('--continue', $command);
        self::assertContains('--concurrent-fragments', $command);
        self::assertContains('20', $command);
        self::assertContains('--progress-delta', $command);
        self::assertContains('0.5', $command);
    }

    public function testBuildForDownloadAcceptsCustomConcurrentFragments(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4', false, 7);

        self::assertSame('7', $command[array_search('--concurrent-fragments', $command, true) + 1]);
    }

    public function testBuildForDownloadAcceptsCustomProgressDelta(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4', false, 7, '1.75');

        self::assertSame('1.75', $command[array_search('--progress-delta', $command, true) + 1]);
    }

    public function testBuildForDownloadUsesBestQualityForYoutubeUrls(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mkv');

        self::assertSame('bestvideo+bestaudio/best', $command[array_search('-f', $command, true) + 1]);
        self::assertContains('mkv', $command);
    }

    public function testBuildForFilenameUsesTheSameFhdSelectorAndMergeFormatAsDownload(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $filenameCommand = $builder->buildForFilename('/tmp/video.%(ext)s', 'fhd', 'mp4');
        $downloadCommand = $builder->buildForDownload('fhd', '/tmp/video.%(ext)s', 'mp4');

        self::assertContains('--get-filename', $filenameCommand);
        self::assertSame(
            $downloadCommand[array_search('-f', $downloadCommand, true) + 1],
            $filenameCommand[array_search('-f', $filenameCommand, true) + 1],
        );
        self::assertSame('mp4', $filenameCommand[array_search('--merge-output-format', $filenameCommand, true) + 1]);
    }

    public function testBuildForDownloadUsesMediumQualityPreset(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('medium', '/tmp/video.%(ext)s', 'mp4');

        self::assertStringStartsWith(
            'bestvideo[ext=mp4][vcodec^=avc1][height<=720]+bestaudio[ext=m4a]',
            $command[array_search('-f', $command, true) + 1],
        );
        self::assertStringContainsString(
            'bestvideo[height<=720]+bestaudio/best[height<=720]/bestvideo[height<=720]+bestaudio/best[height<=720]',
            $command[array_search('-f', $command, true) + 1],
        );
    }

    public function testBuildForDownloadUsesLowQualityPresetForYoutubeUrls(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $command = $builder->buildForDownload('low', '/tmp/video.%(ext)s', 'mp4');

        self::assertStringStartsWith(
            'bestvideo[ext=mp4][vcodec^=avc1][height<=480]+bestaudio[ext=m4a]',
            $command[array_search('-f', $command, true) + 1],
        );
        self::assertStringContainsString(
            'bestvideo[vcodec!^=av01][height<=480]+bestaudio/best[vcodec!^=av01][height<=480]',
            $command[array_search('-f', $command, true) + 1],
        );
    }

    public function testBuildForDownloadDisablesFfmpegHttpPersistence(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('301', '/tmp/video.%(ext)s', 'mp4');

        self::assertContains('--downloader-args', $command);
        self::assertContains('ffmpeg_i:-http_persistent 0', $command);
    }

    public function testBuildForDownloadExtractsBestAudioAsOpus(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('bestaudio', '/tmp/audio.%(ext)s', 'mkv');

        self::assertSame('bestaudio/best', $command[array_search('-f', $command, true) + 1]);
        self::assertContains('--extract-audio', $command);
        self::assertContains('--audio-format', $command);
        self::assertContains('opus', $command);
    }

    public function testBuildForDownloadCanEnableLineBufferedProgressExplicitly(): void
    {
        $builder = new YtDlpCommandBuilder();
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4', true);

        self::assertContains('--newline', $command);
    }

    public function testBuildForRawStreamDownloadDoesNotAddMergeOrExtractFlags(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $command = $builder
            ->loadInfoJson('/tmp/info.json')
            ->buildForRawStreamDownload('137', '/tmp/video.mp4', true, 9, '1.25');

        self::assertContains('--load-info-json', $command);
        self::assertSame('/tmp/info.json', $command[array_search('--load-info-json', $command, true) + 1]);
        self::assertSame('137', $command[array_search('-f', $command, true) + 1]);
        self::assertSame('/tmp/video.mp4', $command[array_search('-o', $command, true) + 1]);
        self::assertContains('--continue', $command);
        self::assertContains('--newline', $command);
        self::assertSame('9', $command[array_search('--concurrent-fragments', $command, true) + 1]);
        self::assertSame('1.25', $command[array_search('--progress-delta', $command, true) + 1]);
        self::assertNotContains('--extract-audio', $command);
        self::assertNotContains('--merge-output-format', $command);
    }

    public function testBuildForRawStreamDownloadAppendsSourceUrlWhenInfoJsonIsNotLoaded(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $command = $builder->buildForRawStreamDownload('140', '/tmp/audio.m4a');

        self::assertSame('https://www.youtube.com/watch?v=123', $command[array_key_last($command)]);
        self::assertNotContains('--load-info-json', $command);
    }

    public function testConstructorAppliesConfiguredSocketTimeout(): void
    {
        putenv('YTD_SOCKET_TIMEOUT=45');
        try {
            $builder = new YtDlpCommandBuilder();
            $command = $builder->buildForDownload('best', '/tmp/out.%(ext)s');

            self::assertContains('--socket-timeout', $command);
            self::assertSame('45', $command[array_search('--socket-timeout', $command, true) + 1]);
        } finally {
            putenv('YTD_SOCKET_TIMEOUT');
        }
    }

    public function testCookiesFromBrowserCanBeConfiguredViaEnv(): void
    {
        putenv('YTD_COOKIES_FILE=none');
        putenv('YTD_COOKIES_FROM_BROWSER=chrome:Profile 12');
        try {
            $builder = new YtDlpCommandBuilder('https://youtube.com/watch?v=123');
            $command = $builder->buildForMetadata();

            self::assertContains('--cookies-from-browser', $command);
            self::assertSame('chrome:Profile 12', $command[array_search('--cookies-from-browser', $command, true) + 1]);
        } finally {
            putenv('YTD_COOKIES_FILE');
            putenv('YTD_COOKIES_FROM_BROWSER');
        }
    }

    public function testSetCookiesFromBrowserOverridesOrRemovesFlag(): void
    {
        $builder = new YtDlpCommandBuilder('https://youtube.com/watch?v=123');
        $builder->setCookiesFromBrowser('firefox');
        $command = $builder->buildForMetadata();

        self::assertContains('--cookies-from-browser', $command);
        self::assertSame('firefox', $command[array_search('--cookies-from-browser', $command, true) + 1]);

        $builder->setCookiesFromBrowser('none');
        $commandWithout = $builder->buildForMetadata();
        self::assertNotContains('--cookies-from-browser', $commandWithout);

        $builder->setCookiesFromBrowser('chrome:Profile 12');
        $builder->setCookiesFromBrowser(null);
        $commandNull = $builder->buildForMetadata();
        self::assertNotContains('--cookies-from-browser', $commandNull);
    }

    public function testCookiesFileTakesPrecedenceOverCookiesFromBrowser(): void
    {
        $tempCookiesFile = sys_get_temp_dir() . '/ytd_test_cookies_' . uniqid() . '.txt';
        file_put_contents($tempCookiesFile, "# Netscape HTTP Cookie File\n");
        putenv('YTD_COOKIES_FILE=' . $tempCookiesFile);
        putenv('YTD_COOKIES_FROM_BROWSER=chrome:Profile 12');

        try {
            $builder = new YtDlpCommandBuilder('https://youtube.com/watch?v=123');
            $command = $builder->buildForMetadata();

            self::assertContains('--cookies', $command);
            self::assertSame($tempCookiesFile, $command[array_search('--cookies', $command, true) + 1]);
            self::assertNotContains('--cookies-from-browser', $command);

            $builder->setCookiesFromBrowser('firefox');
            $browserCommand = $builder->buildForMetadata();
            self::assertContains('--cookies-from-browser', $browserCommand);
            self::assertNotContains('--cookies', $browserCommand);

            $builder->setCookiesFile($tempCookiesFile);
            $fileCommand = $builder->buildForMetadata();
            self::assertContains('--cookies', $fileCommand);
            self::assertNotContains('--cookies-from-browser', $fileCommand);
        } finally {
            putenv('YTD_COOKIES_FILE');
            putenv('YTD_COOKIES_FROM_BROWSER');
            @unlink($tempCookiesFile);
        }
    }

    public function testBuildForDownloadUsesLanguageAwareBestFormat(): void
    {
        $builder = new YtDlpCommandBuilder(audioLanguage: 'ru');
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mkv');

        self::assertSame(
            'bestvideo+bestaudio[language^=ru]/bestvideo+bestaudio/best',
            $command[array_search('-f', $command, true) + 1],
        );
    }

    public function testBuildForDownloadUsesLanguageAwareFhdMp4Format(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123', audioLanguage: 'ru');
        $command = $builder->buildForDownload('fhd', '/tmp/video.%(ext)s', 'mp4');

        $format = $command[array_search('-f', $command, true) + 1];
        self::assertStringContainsString('bestaudio[language^=ru][ext=m4a]', $format);
        self::assertStringContainsString('bestaudio[ext=m4a]', $format);
    }

    public function testBuildForDownloadAudioOnlyUsesLanguageAwareSelector(): void
    {
        $builder = new YtDlpCommandBuilder(audioLanguage: 'ru');
        $command = $builder->buildForDownload('bestaudio', '/tmp/audio.%(ext)s', 'opus');

        self::assertSame(
            'bestaudio[language^=ru]/bestaudio/best',
            $command[array_search('-f', $command, true) + 1],
        );
    }

    public function testSetAudioLanguageOverridesConfiguredLanguage(): void
    {
        $builder = new YtDlpCommandBuilder(audioLanguage: 'ru');
        $builder->setAudioLanguage('none');
        $command = $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mkv');

        self::assertSame('bestvideo+bestaudio/best', $command[array_search('-f', $command, true) + 1]);
    }

    public function testBuildForDownloadIncludesPlayerClientForYoutubeUrls(): void
    {
        $youtubeBuilder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $command = $youtubeBuilder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4');

        self::assertContains('--extractor-args', $command);
        self::assertContains('youtube:player_client=tv_samsung,visionos', $command);

        $rawCommand = $youtubeBuilder->buildForRawStreamDownload('137', '/tmp/raw.mp4');
        self::assertContains('--extractor-args', $rawCommand);
        self::assertContains('youtube:player_client=tv_samsung,visionos', $rawCommand);

        $metadataCommand = $youtubeBuilder->buildForMetadata();
        self::assertContains('--extractor-args', $metadataCommand);
        self::assertContains('youtube:player_client=tv_samsung,visionos', $metadataCommand);

        $otherBuilder = new YtDlpCommandBuilder('https://vimeo.com/123456');
        $otherCommand = $otherBuilder->buildForDownload('best', '/tmp/video.%(ext)s', 'mp4');
        self::assertNotContains('--extractor-args', $otherCommand);
        $otherMetadataCommand = $otherBuilder->buildForMetadata();
        self::assertNotContains('--extractor-args', $otherMetadataCommand);
    }

    public function testBuilderDoesNotSuppressWarningsByDefault(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');

        self::assertNotContains('--no-warnings', $builder->buildForMetadata());
        self::assertNotContains('--no-warnings', $builder->buildForDownload('best', '/tmp/video.%(ext)s', 'mkv'));
    }

    public function testDisableCookiesAndDisableForcedPlayerClient(): void
    {
        $builder = new YtDlpCommandBuilder('https://www.youtube.com/watch?v=123');
        $builder->setCookiesFile('/tmp/cookies.txt');
        self::assertTrue($builder->hasCookies());

        $builder->disableCookies()->setForceYoutubePlayerClient(false);
        $command = $builder->buildForMetadata();

        self::assertFalse($builder->hasCookies());
        self::assertNotContains('--cookies', $command);
        self::assertNotContains('--cookies-from-browser', $command);
        self::assertContains('--no-cookies', $command);
        self::assertNotContains('--extractor-args', $command);
    }
}
