<?php

/**
 * List retained debug bar profiles.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'debugbar:profiles',
    description: 'List retained Maho Debug Bar profiles',
)]
class DebugbarProfiles extends BaseMahoCommand
{
    #[\Override]
    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum profiles to show', '20');
    }

    public function __invoke(InputInterface $input, OutputInterface $output): int
    {
        $this->initMaho();

        $limit = max(1, min(200, (int) $input->getOption('limit')));
        $profiles = (new \MM_DebugBar_Model_Storage())->listProfiles($limit);

        if ($profiles === []) {
            $output->writeln('<info>No retained profiles.</info>');
            return self::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['ID', 'Captured (UTC)', 'Method', 'Path', 'Status', 'Duration ms', 'Queries', 'Repeated', 'Findings', 'Size']);
        foreach ($profiles as $profile) {
            $request = $profile['request'];
            $meta = $profile['meta'];
            $queries = $profile['queries'];
            $table->addRow([
                $profile['id'],
                gmdate('Y-m-d H:i:s', (int) $profile['captured_at']),
                $request['method'] ?? '',
                $request['path'] ?? '',
                $request['status_code'] ?? '',
                number_format((float) ($meta['duration_ms'] ?? 0), 2, '.', ''),
                $queries['count'] ?? 0,
                $queries['repeated_groups'] ?? 0,
                $profile['findings'] ?? 0,
                $this->humanReadableSize((int) ($profile['size'] ?? 0)),
            ]);
        }
        $table->render();

        return self::SUCCESS;
    }
}
