<?php

declare(strict_types=1);

namespace YtdPhp\Download\YtDlp;

final class YtDlpCommandBuilder
{
    /** @var list<string> */
    private array $command;

    private ?string $audioLanguage = null;

    private bool $forceYoutubePlayerClient = true;

    private YtDlpFormatSelector $formatSelector;

    /**
     * @param list<string> $baseFlags
     */
    public function __construct(
        private readonly ?string $url = null,
        bool $allowPlaylist = false,
        array $baseFlags = ['--ignore-config'],
        ?string $audioLanguage = null,
        ?YtDlpFormatSelector $formatSelector = null,
    ) {
        $this->audioLanguage = $audioLanguage !== null
            ? self::normalizeLanguage($audioLanguage)
            : self::resolveConfiguredAudioLanguage();
        $this->formatSelector = $formatSelector ?? new YtDlpFormatSelector();

        $ytDlp = \getenv('YT_DLP_PATH') ?: 'yt-dlp';
        $this->command = [$ytDlp];

        $socketTimeout = YtDlpEnvironmentConfig::resolveSocketTimeout();
        if ($socketTimeout !== null && !\in_array('--socket-timeout', $baseFlags, true)) {
            $baseFlags = [...$baseFlags, '--socket-timeout', $socketTimeout];
        }

        $flags = $baseFlags;
        if (!$allowPlaylist) {
            \array_unshift($flags, '--no-playlist');
        }
        $this->command = [...$this->command, ...$flags];

        $defaultCookiesFile = self::resolveConfiguredCookiesFile();
        if (
            $defaultCookiesFile !== null
            && !\in_array('--cookies', $baseFlags, true)
            && !\in_array('--cookies-from-browser', $baseFlags, true)
        ) {
            $this->setCookiesFile($defaultCookiesFile);
        } else {
            $defaultCookies = \trim((string) (\getenv('YTD_COOKIES_FROM_BROWSER') ?: ''));
            if (
                $defaultCookies !== ''
                && !\in_array('--cookies-from-browser', $baseFlags, true)
                && !\in_array('--cookies', $baseFlags, true)
            ) {
                $this->setCookiesFromBrowser($defaultCookies);
            }
        }
    }

    public static function resolveConfiguredCookiesFile(): ?string
    {
        return YtDlpEnvironmentConfig::resolveConfiguredCookiesFile();
    }

    public static function normalizeLanguage(?string $language): ?string
    {
        return YtDlpEnvironmentConfig::normalizeLanguage($language);
    }

    public static function resolveConfiguredAudioLanguage(): ?string
    {
        return YtDlpEnvironmentConfig::resolveConfiguredAudioLanguage();
    }

    public function setAudioLanguage(?string $language): self
    {
        $this->audioLanguage = self::normalizeLanguage($language);

        return $this;
    }

    public function getAudioLanguage(): ?string
    {
        return $this->audioLanguage;
    }

    public function setForceYoutubePlayerClient(bool $force): self
    {
        $this->forceYoutubePlayerClient = $force;

        return $this;
    }

    public function isYoutubeSource(): bool
    {
        return $this->isYoutubeUrl($this->url);
    }

    public function hasCookies(): bool
    {
        return \in_array('--cookies', $this->command, true)
            || \in_array('--cookies-from-browser', $this->command, true);
    }

    public function disableCookies(): self
    {
        $this->removeFlagWithValue('--cookies');
        $this->removeFlagWithValue('--cookies-from-browser');
        if (!\in_array('--no-cookies', $this->command, true)) {
            $this->command[] = '--no-cookies';
        }

        return $this;
    }

    public function setCookiesFile(?string $cookiesFile): self
    {
        $this->removeFlagWithValue('--cookies');

        if (\is_string($cookiesFile)) {
            $trimmed = \trim($cookiesFile);
            if (\strtolower($trimmed) === 'none') {
                $this->removeFlagWithValue('--cookies-from-browser');
            } elseif ($trimmed !== '') {
                $this->removeFlagWithValue('--cookies-from-browser');
                $this->removeFlag('--no-cookies');
                $this->command[] = '--cookies';
                $this->command[] = $trimmed;
            }
        }

        return $this;
    }

    public function setCookiesFromBrowser(?string $cookiesFromBrowser): self
    {
        $this->removeFlagWithValue('--cookies-from-browser');

        if (\is_string($cookiesFromBrowser)) {
            $trimmed = \trim($cookiesFromBrowser);
            if (\strtolower($trimmed) === 'none') {
                $this->removeFlagWithValue('--cookies');
            } elseif ($trimmed !== '') {
                $this->removeFlagWithValue('--cookies');
                $this->removeFlag('--no-cookies');
                $this->command[] = '--cookies-from-browser';
                $this->command[] = $trimmed;
            }
        }

        return $this;
    }

    public function setProxy(?string $proxy): self
    {
        if (\is_string($proxy) && $proxy !== '') {
            $this->command[] = $proxy;
        }

        return $this;
    }

    public function setInsecure(bool $insecure): self
    {
        if ($insecure) {
            $this->command[] = '--no-check-certificate';
        }

        return $this;
    }

    public function addArg(string $arg): self
    {
        $this->command[] = $arg;

        return $this;
    }

    public function loadInfoJson(?string $jsonPath): self
    {
        if (\is_string($jsonPath) && $jsonPath !== '') {
            $this->command[] = '--load-info-json';
            $this->command[] = $jsonPath;
        }

        return $this;
    }

    /**
     * @return list<string>
     */
    public function buildForMetadata(): array
    {
        $command = $this->command;
        \array_splice($command, 1, 0, ['--dump-json']);
        $command = $this->appendYoutubePlayerClient($command);
        if (\is_string($this->url) && $this->url !== '') {
            $command[] = $this->url;
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    public function buildForPlaylistMetadata(): array
    {
        $command = [...$this->command, '--flat-playlist', '--dump-single-json'];
        if (\is_string($this->url) && $this->url !== '') {
            $command[] = $this->url;
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    public function buildForPlaylistItemMetadata(int $playlistIndex): array
    {
        $command = [...$this->command, '--dump-single-json', '--playlist-items', (string) $playlistIndex];
        if (\is_string($this->url) && $this->url !== '') {
            $command[] = $this->url;
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    public function buildForFilename(
        ?string $outputPath = null,
        string $formatCode = 'best',
        string $outputFormat = 'mkv',
        bool $allow4k = false,
    ): array {
        $command = $this->command;
        \array_splice($command, 1, 0, ['--get-filename']);
        if (\is_string($outputPath) && $outputPath !== '') {
            $command[] = '-o';
            $command[] = $outputPath;
        }
        $command = $this->formatSelector->applyFormatArgs(
            $command,
            $formatCode,
            $outputFormat,
            $this->isYoutubeUrl($this->url),
            $this->audioLanguage,
        );
        if (\is_string($this->url) && $this->url !== '') {
            $command[] = $this->url;
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    public function buildForDownload(
        string $formatCode,
        string $outputTemplate,
        string $outputFormat = 'mkv',
        bool $lineBufferedProgress = false,
        int $concurrentFragments = 20,
        string $progressDelta = '0.5',
        bool $allow4k = false,
    ): array {
        $command = [...$this->command, '-o', $outputTemplate];
        $command = $this->formatSelector->applyFormatArgs(
            $command,
            $formatCode,
            $outputFormat,
            $this->isYoutubeUrl($this->url),
            $this->audioLanguage,
        );
        $command[] = '--downloader-args';
        $command[] = 'ffmpeg_i:-http_persistent 0';
        $command[] = '--postprocessor-args';
        $command[] = 'ffmpeg:-movflags faststart';
        $command[] = '--continue';
        $command[] = '--progress';
        $command[] = '--progress-delta';
        $command[] = $progressDelta;
        if ($lineBufferedProgress) {
            $command[] = '--newline';
        }
        $command[] = '--concurrent-fragments';
        $command[] = (string) \max(1, $concurrentFragments);
        $command = $this->appendYoutubePlayerClient($command);

        if (\is_string($this->url) && $this->url !== '' && !\in_array('--load-info-json', $command, true)) {
            $command[] = $this->url;
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    public function buildForRawStreamDownload(
        string $formatCode,
        string $outputPath,
        bool $lineBufferedProgress = true,
        int $concurrentFragments = 20,
        string $progressDelta = '0.5',
    ): array {
        $command = [...$this->command, '-o', $outputPath, '-f', $formatCode];
        $command[] = '--continue';
        $command[] = '--progress';
        $command[] = '--progress-delta';
        $command[] = $progressDelta;
        if ($lineBufferedProgress) {
            $command[] = '--newline';
        }
        $command[] = '--concurrent-fragments';
        $command[] = (string) \max(1, $concurrentFragments);
        $command = $this->appendYoutubePlayerClient($command);
        if (\is_string($this->url) && $this->url !== '' && !\in_array('--load-info-json', $command, true)) {
            $command[] = $this->url;
        }

        return $command;
    }

    private function removeFlagWithValue(string $flag): void
    {
        $filtered = [];
        $skipNext = false;
        foreach ($this->command as $arg) {
            if ($skipNext) {
                $skipNext = false;
                continue;
            }
            if ($arg === $flag) {
                $skipNext = true;
                continue;
            }
            $filtered[] = $arg;
        }
        $this->command = $filtered;
    }

    private function removeFlag(string $flag): void
    {
        $this->command = \array_values(\array_filter(
            $this->command,
            static fn(string $arg): bool => $arg !== $flag,
        ));
    }

    /**
     * @param list<string> $command
     * @return list<string>
     */
    private function appendYoutubePlayerClient(array $command): array
    {
        if (
            $this->forceYoutubePlayerClient
            && $this->isYoutubeUrl($this->url)
            && !\in_array('--extractor-args', $command, true)
        ) {
            $command[] = '--extractor-args';
            $command[] = 'youtube:player_client=tv_samsung,visionos';
        }

        return $command;
    }

    private function isYoutubeUrl(?string $videoUrl): bool
    {
        if (!\is_string($videoUrl) || $videoUrl === '') {
            return false;
        }

        $hostname = \strtolower((string) (\parse_url($videoUrl, PHP_URL_HOST) ?? ''));
        if ($hostname === '') {
            $hostname = \strtolower((string) (\parse_url('//' . \ltrim($videoUrl, '/'), PHP_URL_HOST) ?? ''));
        }

        return $hostname === 'youtube.com'
            || $hostname === 'youtu.be'
            || \str_ends_with($hostname, '.youtube.com')
            || \str_ends_with($hostname, '.youtu.be');
    }
}
