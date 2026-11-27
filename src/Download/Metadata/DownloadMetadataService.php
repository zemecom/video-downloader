<?php

declare(strict_types=1);

namespace YtdPhp\Download\Metadata;

use Symfony\Component\Process\Process;
use YtdPhp\Download\DownloadResult;
use YtdPhp\Download\Process\DownloadTemporaryStorage;
use YtdPhp\Download\YtDlp\YtDlpCommandBuilder;
use YtdPhp\Download\YtDlp\YtDlpGateway;
use YtdPhp\Shared\ConsoleLogger;

final readonly class DownloadMetadataService
{
    public function __construct(
        private YtDlpGateway $ytDlpClient,
        private ConsoleLogger $logger,
        private DownloadTemporaryStorage $temporaryStorage,
    ) {}

    public function fetch(
        string $videoUrl,
        ?string $proxy,
        bool $insecure,
        ?string $cookiesFromBrowser = null,
        ?string $cookiesFile = null,
    ): DownloadMetadataFetchResult {
        $this->logger->info('⏳ Получаю метаданные...');

        $primaryBuilder = $this->createBuilder(
            videoUrl: $videoUrl,
            proxy: $proxy,
            insecure: $insecure,
            cookiesFromBrowser: $cookiesFromBrowser,
            cookiesFile: $cookiesFile,
            disableCookies: false,
            forceYoutubePlayerClient: true,
        );
        $hasCookiesInitially = $primaryBuilder->hasCookies();
        $isYoutubeSource = $primaryBuilder->isYoutubeSource();

        $process = $this->ytDlpClient->runCaptured($primaryBuilder->buildForMetadata());
        if ($process->isSuccessful()) {
            return $this->buildSuccessResult($process, false, true);
        }

        $detail = $this->ytDlpClient->getProcessErrorDetail($process, 'metadata_failed');
        $usedNoCookies = false;

        if ($hasCookiesInitially && $this->shouldRetryWithoutCookies($detail)) {
            $this->logger->warning('⚠️ Не удалось получить метаданные с куками; повторяю попытку без куков...');
            $noCookiesBuilder = $this->createBuilder(
                videoUrl: $videoUrl,
                proxy: $proxy,
                insecure: $insecure,
                cookiesFromBrowser: $cookiesFromBrowser,
                cookiesFile: $cookiesFile,
                disableCookies: true,
                forceYoutubePlayerClient: true,
            );
            $process = $this->ytDlpClient->runCaptured($noCookiesBuilder->buildForMetadata());
            if ($process->isSuccessful()) {
                return $this->buildSuccessResult($process, true, true);
            }

            $detail = $this->ytDlpClient->getProcessErrorDetail($process, 'metadata_failed');
            $usedNoCookies = true;
        }

        if ($isYoutubeSource && $this->shouldRetryWithDefaultPlayerClient($detail, $usedNoCookies)) {
            $this->logger->warning('⚠️ Не удалось получить метаданные с клиентом tv_samsung,visionos; пробую стандартные клиенты yt-dlp...');
            $restoreCookies = $hasCookiesInitially && $usedNoCookies && $this->requiresCookiesHint($detail);
            $disableCookies = $hasCookiesInitially ? !$restoreCookies : false;

            $defaultClientBuilder = $this->createBuilder(
                videoUrl: $videoUrl,
                proxy: $proxy,
                insecure: $insecure,
                cookiesFromBrowser: $cookiesFromBrowser,
                cookiesFile: $cookiesFile,
                disableCookies: $disableCookies,
                forceYoutubePlayerClient: false,
            );
            $process = $this->ytDlpClient->runCaptured($defaultClientBuilder->buildForMetadata());
            if ($process->isSuccessful()) {
                return $this->buildSuccessResult($process, $disableCookies, false);
            }

            $detail = $this->ytDlpClient->getProcessErrorDetail($process, 'metadata_failed');
        }

        return $this->buildFailureResult($detail);
    }

    private function createBuilder(
        string $videoUrl,
        ?string $proxy,
        bool $insecure,
        ?string $cookiesFromBrowser,
        ?string $cookiesFile,
        bool $disableCookies,
        bool $forceYoutubePlayerClient,
    ): YtDlpCommandBuilder {
        $builder = new YtDlpCommandBuilder($videoUrl);
        $builder->setProxy($proxy)
            ->setInsecure($insecure)
            ->setForceYoutubePlayerClient($forceYoutubePlayerClient);

        if ($disableCookies) {
            return $builder->disableCookies();
        }

        if ($cookiesFile !== null) {
            $builder->setCookiesFile($cookiesFile);
        } elseif ($cookiesFromBrowser !== null) {
            $builder->setCookiesFromBrowser($cookiesFromBrowser);
        }

        return $builder;
    }

    private function buildSuccessResult(
        Process $process,
        bool $disableCookies,
        bool $forceYoutubePlayerClient,
    ): DownloadMetadataFetchResult {
        $tempJsonPath = $this->temporaryStorage->writeTemporaryFile('ytd_', $process->getOutput());
        if ($tempJsonPath === null) {
            return DownloadMetadataFetchResult::failure(new DownloadResult('failed', 'tempfile_failed'));
        }

        $metadata = \json_decode($process->getOutput(), true);
        if (!\is_array($metadata)) {
            $metadata = [];
        }

        return DownloadMetadataFetchResult::success(new DownloadMetadata(
            $tempJsonPath,
            $metadata,
            $disableCookies,
            $forceYoutubePlayerClient,
        ));
    }

    private function buildFailureResult(string $detail): DownloadMetadataFetchResult
    {
        $lines = \array_values(\array_filter(\array_map('trim', \explode("\n", $detail))));
        $warningLines = [];
        $errorLines = [];

        foreach ($lines as $line) {
            if (\str_starts_with($line, 'WARNING:')) {
                $warningLines[] = $line;
                continue;
            }
            $errorLines[] = $line;
        }

        $this->logger->error('😭 Ой, во время загрузки или получения метаданных произошла ошибка.');
        foreach ($warningLines as $warningLine) {
            $this->logger->warning($warningLine);
        }

        $primaryDetail = $errorLines !== [] ? \implode("\n", $errorLines) : $detail;
        $this->logger->error('❌ Подробности: ' . $primaryDetail);

        return DownloadMetadataFetchResult::failure(new DownloadResult('failed', $primaryDetail));
    }

    private function shouldRetryWithoutCookies(string $detail): bool
    {
        return $this->isFormatUnavailableDetail($detail)
            || \str_contains($detail, 'HTTP Error 403')
            || \str_contains($detail, 'HTTP 403');
    }

    private function shouldRetryWithDefaultPlayerClient(string $detail, bool $usedNoCookies): bool
    {
        if ($this->isFormatUnavailableDetail($detail)) {
            return true;
        }

        return $usedNoCookies && $this->requiresCookiesHint($detail);
    }

    private function isFormatUnavailableDetail(string $detail): bool
    {
        return \str_contains($detail, 'Requested format is not available')
            || \str_contains($detail, 'Only images are available');
    }

    private function requiresCookiesHint(string $detail): bool
    {
        return \str_contains($detail, 'Sign in to confirm')
            || \str_contains($detail, 'not a bot');
    }
}
