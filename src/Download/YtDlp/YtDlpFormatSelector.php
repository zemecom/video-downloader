<?php

declare(strict_types=1);

namespace YtdPhp\Download\YtDlp;

/**
 * Формирует аргументы выбора формата (-f) и контейнера для yt-dlp.
 */
final class YtDlpFormatSelector
{
    private const string BEST_FORMAT = 'bestvideo+bestaudio/best';

    /**
     * @param list<string> $command
     * @return list<string>
     */
    public function applyFormatArgs(
        array $command,
        string $formatCode,
        string $outputFormat,
        bool $isYoutube,
        ?string $audioLanguage,
    ): array {
        return match ($formatCode) {
            'bestaudio' => [...$command, '-f', $this->audioOnlySelector($audioLanguage), '--extract-audio', '--audio-format', 'opus'],
            'best' => [...$command, '-f', $this->bestFormatSelector($audioLanguage), '--merge-output-format', $outputFormat],
            'fhd' => [...$command, '-f', $this->presetFormatSelector(1080, $outputFormat, $isYoutube, $audioLanguage), '--merge-output-format', $outputFormat],
            'medium' => [...$command, '-f', $this->presetFormatSelector(720, $outputFormat, $isYoutube, $audioLanguage), '--merge-output-format', $outputFormat],
            'low' => [...$command, '-f', $this->presetFormatSelector(480, $outputFormat, $isYoutube, $audioLanguage), '--merge-output-format', $outputFormat],
            default => [...$command, '-f', $formatCode, '--merge-output-format', $outputFormat],
        };
    }

    private function bestFormatSelector(?string $audioLanguage): string
    {
        if ($audioLanguage !== null) {
            return 'bestvideo+bestaudio[language^=' . $audioLanguage . ']/bestvideo+bestaudio/best';
        }

        return self::BEST_FORMAT;
    }

    private function audioOnlySelector(?string $audioLanguage): string
    {
        if ($audioLanguage !== null) {
            return 'bestaudio[language^=' . $audioLanguage . ']/bestaudio/best';
        }

        return 'bestaudio/best';
    }

    private function presetFormatSelector(
        int $maxHeight,
        string $outputFormat,
        bool $isYoutube,
        ?string $audioLanguage,
    ): string {
        if ($outputFormat === 'mp4') {
            return $this->presetBrowserMp4FormatSelector($maxHeight, $audioLanguage)
                . '/'
                . $this->presetFallbackFormatSelector($maxHeight, $isYoutube, $audioLanguage);
        }

        return $this->presetFallbackFormatSelector($maxHeight, $isYoutube, $audioLanguage);
    }

    private function presetBrowserMp4FormatSelector(int $maxHeight, ?string $audioLanguage): string
    {
        $h = (string) $maxHeight;
        if ($audioLanguage !== null) {
            return "bestvideo[ext=mp4][vcodec^=avc1][height<={$h}]+bestaudio[language^={$audioLanguage}][ext=m4a]/"
                . "bestvideo[ext=mp4][vcodec^=avc1][height<={$h}]+bestaudio[ext=m4a]/"
                . "best[ext=mp4][vcodec^=avc1][acodec^=mp4a][height<={$h}]/"
                . "bestvideo[ext=mp4][height<={$h}]+bestaudio[language^={$audioLanguage}][ext=m4a]/"
                . "bestvideo[ext=mp4][height<={$h}]+bestaudio[ext=m4a]/"
                . "best[ext=mp4][height<={$h}]";
        }

        return "bestvideo[ext=mp4][vcodec^=avc1][height<={$h}]+bestaudio[ext=m4a]/"
            . "best[ext=mp4][vcodec^=avc1][acodec^=mp4a][height<={$h}]/"
            . "bestvideo[ext=mp4][height<={$h}]+bestaudio[ext=m4a]/"
            . "best[ext=mp4][height<={$h}]";
    }

    private function presetFallbackFormatSelector(
        int $maxHeight,
        bool $isYoutube,
        ?string $audioLanguage,
    ): string {
        return $isYoutube
            ? $this->presetNonAv1FormatSelector($maxHeight, $audioLanguage)
            : $this->presetStandardFormatSelector($maxHeight, $audioLanguage);
    }

    private function presetNonAv1FormatSelector(int $maxHeight, ?string $audioLanguage): string
    {
        $h = (string) $maxHeight;
        if ($audioLanguage !== null) {
            return "bestvideo[vcodec!^=av01][height<={$h}]+bestaudio[language^={$audioLanguage}]/"
                . "bestvideo[vcodec!^=av01][height<={$h}]+bestaudio/"
                . "best[vcodec!^=av01][height<={$h}]/"
                . "bestvideo[height<={$h}]+bestaudio[language^={$audioLanguage}]/"
                . "bestvideo[height<={$h}]+bestaudio/"
                . "best[height<={$h}]";
        }

        return "bestvideo[vcodec!^=av01][height<={$h}]+bestaudio/best[vcodec!^=av01][height<={$h}]/bestvideo[height<={$h}]+bestaudio/best[height<={$h}]";
    }

    private function presetStandardFormatSelector(int $maxHeight, ?string $audioLanguage): string
    {
        $h = (string) $maxHeight;
        if ($audioLanguage !== null) {
            return "bestvideo[height<={$h}]+bestaudio[language^={$audioLanguage}]/"
                . "bestvideo[height<={$h}]+bestaudio/"
                . "best[height<={$h}]";
        }

        return "bestvideo[height<={$h}]+bestaudio/best[height<={$h}]/bestvideo[height<={$h}]+bestaudio/best[height<={$h}]";
    }
}
