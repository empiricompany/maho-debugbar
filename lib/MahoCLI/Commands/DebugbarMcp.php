<?php

/**
 * Start the debug bar MCP stdio server.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'dev:debugbar:mcp',
    description: 'Start the read-only MCP stdio server for retained Maho Debug Bar profiles',
)]
class DebugbarMcp extends BaseMahoCommand
{
    public function __invoke(OutputInterface $output): int
    {
        if (!class_exists(\React\Stream\ReadableResourceStream::class)) {
            $output->writeln('<error>react/stream is not installed. Run: composer require react/stream</error>');
            return Command::FAILURE;
        }

        $this->initMaho();

        (new \MM_DebugBar_Model_Mcp_Server())->run();

        return Command::SUCCESS;
    }
}
