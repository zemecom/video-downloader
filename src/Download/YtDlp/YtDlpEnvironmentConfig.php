<?php

declare(strict_types=1);

namespace YtdPhp\Download\YtDlp;

/**
 * Разрешает настройки окружения yt-dlp (cookies, таймаут сокета, язык аудио).
 */
final class YtDlpEnvironmentConfig
{
    public static function resolveConfiguredCookiesFile(): ?string
    {
        $cookiesFile = \trim((string) (\getenv('YTD_COOKIES_FILE') ?: ''));
        if ($cookiesFile === '' || \strtolower($cookiesFile) === 'none') {
            return null;
        }

        if (\str_starts_with($cookiesFile, '~')) {
            $home = \getenv('HOME');
            if (\is_string($home) && $home !== '') {
                $suffix = \ltrim(\substr($cookiesFile, 1), DIRECTORY_SEPARATOR);
                $cookiesFile = $suffix === '' ? $home : $home . DIRECTORY_SEPARATOR . $suffix;
            }
        } elseif (!\str_starts_with($cookiesFile, DIRECTORY_SEPARATOR) && !(\strlen($cookiesFile) > 1 && \ctype_alpha($cookiesFile[0]) && $cookiesFile[1] === ':')) {
            $projectRoot = \getenv('YTD_PROJECT_ROOT');
            $baseDir = (\is_string($projectRoot) && $projectRoot !== '') ? $projectRoot : (\getcwd() ?: \dirname(__DIR__, 3));
            $cookiesFile = \rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $cookiesFile;
        }

        return \is_file($cookiesFile) ? $cookiesFile : null;
    }

    public static function normalizeLanguage(?string $language): ?string
    {
        if ($language === null) {
            return null;
        }

        $trimmed = \strtolower(\trim($language));
        if ($trimmed === '' || \in_array($trimmed, ['none', 'off', '0', 'false', 'no'], true)) {
            return null;
        }

        return $trimmed;
    }

    public static function resolveConfiguredAudioLanguage(): ?string
    {
        $lang = \getenv('YTD_AUDIO_LANG');

        return \is_string($lang) ? self::normalizeLanguage($lang) : null;
    }

    public static function resolveSocketTimeout(): ?string
    {
        $socketTimeout = \trim((string) (\getenv('YTD_SOCKET_TIMEOUT') ?: '30'));

        return $socketTimeout !== '' && \ctype_digit($socketTimeout) ? $socketTimeout : null;
    }
}
