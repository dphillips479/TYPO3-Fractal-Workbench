<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Command;

use DPhillips\Typo3Fractal\Configuration\Typo3FractalConfigurationResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Site\SiteFinder;
use Typo3Fractal\Cli\ConfigurationSnapshotCommand;

#[AsCommand(
    name: 'typo3-fractal:configuration:snapshot',
    description: 'Export a portable Standalone configuration snapshot for one TYPO3 Site.',
)]
final class ExportConfigurationSnapshotCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly Typo3FractalConfigurationResolver $configurationResolver,
        private readonly ConfigurationSnapshotCommand $snapshotCommand,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('site', InputArgument::REQUIRED, 'TYPO3 Site identifier')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write atomically to this file instead of stdout')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Replace an existing regular output file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $siteIdentifier = $input->getArgument('site');
        $outputPath = $input->getOption('output');
        if (!is_string($siteIdentifier) || $siteIdentifier === ''
            || ($outputPath !== null && (!is_string($outputPath) || $outputPath === ''))
        ) {
            $io->error('Provide a valid Site identifier and optional output path.');

            return Command::INVALID;
        }

        try {
            $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
            $configuration = $this->configurationResolver->resolveForSite($site);
            $json = $this->snapshotCommand->render(
                $configuration,
                ['fluid.core'],
                $this->unavailableCapabilities($configuration->effective->renderer),
            );
            if ($outputPath === null) {
                $output->write($json);

                return Command::SUCCESS;
            }
            $this->writeAtomically($outputPath, $json, (bool)$input->getOption('force'));
            $io->success(sprintf('Wrote TYPO3 Fractal snapshot for Site "%s".', $siteIdentifier));

            return Command::SUCCESS;
        } catch (\Throwable) {
            $io->error('The TYPO3 Fractal Site snapshot could not be exported.');

            return Command::FAILURE;
        }
    }

    /** @return list<string> */
    private function unavailableCapabilities(string $renderer): array
    {
        $capabilities = ['runtime.typo3', 'typo3.request'];
        if ($renderer === 'typo3.native') {
            $capabilities[] = 'renderer.typo3-native';
        }
        sort($capabilities, SORT_STRING);

        return $capabilities;
    }

    private function writeAtomically(string $target, string $contents, bool $force): void
    {
        $parent = realpath(dirname($target));
        if ($parent === false || !is_dir($parent) || is_link(dirname($target))) {
            throw new \RuntimeException('Snapshot output parent is unavailable.');
        }
        if ((file_exists($target) || is_link($target)) && (!$force || !is_file($target) || is_link($target))) {
            throw new \RuntimeException('Snapshot output exists or is unsafe.');
        }
        $stage = $parent . '/.typo3-fractal-snapshot-' . bin2hex(random_bytes(12));
        try {
            $written = file_put_contents($stage, $contents, LOCK_EX);
            if ($written !== strlen($contents)
                || !hash_equals(hash('sha256', $contents), hash_file('sha256', $stage))
            ) {
                throw new \RuntimeException('Staged snapshot failed verification.');
            }
            if (!rename($stage, $target)) {
                throw new \RuntimeException('Snapshot could not be atomically promoted.');
            }
        } finally {
            if (is_file($stage) && !is_link($stage)) {
                unlink($stage);
            }
        }
    }
}
