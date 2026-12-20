<?php

/**
 * Prune expired debug bar profiles.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'debugbar:prune',
    description: 'Prune retained Maho Debug Bar profiles',
)]
class DebugbarPrune extends BaseMahoCommand
{
    #[\Override]
    protected function configure(): void
    {
        $this->addOption('max-profiles', null, InputOption::VALUE_REQUIRED, 'Override retained profile count');
        $this->addOption('max-age-minutes', null, InputOption::VALUE_REQUIRED, 'Override maximum profile age in minutes');
    }

    public function __invoke(InputInterface $input, OutputInterface $output): int
    {
        $this->initMaho();

        $maxProfiles = $input->getOption('max-profiles');
        $maxAge = $input->getOption('max-age-minutes');
        $removed = (new \MM_DebugBar_Model_Storage())->prune(
            $maxProfiles !== null ? max(1, (int) $maxProfiles) : null,
            $maxAge !== null ? max(1, (int) $maxAge) : null,
        );

        $output->writeln('<info>Removed ' . $removed . ' profile(s).</info>');
        return self::SUCCESS;
    }
}
