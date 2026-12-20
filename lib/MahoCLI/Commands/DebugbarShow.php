<?php

/**
 * Show one retained debug bar profile.
 *
 * SPDX-FileCopyrightText: 2026 Empiricompany <https://empiricompany.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

namespace MahoCLI\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'debugbar:show',
    description: 'Show a retained Maho Debug Bar profile',
)]
class DebugbarShow extends BaseMahoCommand
{
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Profile UUID');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print the raw profile JSON');
    }

    public function __invoke(InputInterface $input, OutputInterface $output): int
    {
        $this->initMaho();

        $id = (string) $input->getArgument('id');
        $profile = (new \MM_DebugBar_Model_Storage())->load($id);
        if ($profile === null) {
            $output->writeln('<error>Profile not found or expired.</error>');
            return self::FAILURE;
        }

        if ($input->getOption('json')) {
            $output->writeln(\Mage::helper('core')->jsonEncode($profile));
            return self::SUCCESS;
        }

        $request = is_array($profile['request'] ?? null) ? $profile['request'] : [];
        $meta = is_array($profile['meta'] ?? null) ? $profile['meta'] : [];
        $queries = is_array($profile['queries'] ?? null) ? $profile['queries'] : [];
        $cache = is_array($profile['cache'] ?? null) ? $profile['cache'] : [];
        $layout = is_array($profile['layout'] ?? null) ? $profile['layout'] : [];
        $logs = is_array($profile['logs'] ?? null) ? $profile['logs'] : [];
        $exceptions = is_array($profile['exceptions'] ?? null) ? $profile['exceptions'] : [];
        $emails = is_array($profile['emails'] ?? null) ? $profile['emails'] : [];
        $findings = is_array($profile['findings'] ?? null) ? $profile['findings'] : [];

        $output->writeln('<info>Profile:</info> ' . $profile['id']);
        $output->writeln(sprintf(
            '<info>Request:</info> %s %s -> %s (%.2f ms)',
            (string) ($request['method'] ?? ''),
            (string) ($request['path'] ?? ''),
            (string) ($request['status_code'] ?? ''),
            (float) ($meta['duration_ms'] ?? 0),
        ));
        $output->writeln(sprintf(
            '<info>Context:</info> area=%s store=%s (%s) design=%s/%s php=%s maho=%s',
            (string) ($request['area'] ?? ''),
            (string) ($request['store_code'] ?? ''),
            (string) ($request['store_id'] ?? ''),
            (string) ($request['design_package'] ?? ''),
            (string) ($request['design_theme'] ?? ''),
            (string) ($meta['php_version'] ?? ''),
            (string) ($meta['maho_version'] ?? ''),
        ));
        $output->writeln(sprintf(
            '<info>Queries:</info> %d (%.2f ms), repeated groups: %d, omitted: %d',
            (int) ($queries['count'] ?? 0),
            (float) ($queries['total_duration_ms'] ?? 0),
            count(is_array($queries['repeated_groups'] ?? null) ? $queries['repeated_groups'] : []),
            (int) ($queries['omitted'] ?? 0),
        ));
        $output->writeln(sprintf(
            '<info>Cache:</info> hits=%d misses=%d miss_rate=%.1f%% writes=%d',
            (int) ($cache['hits'] ?? 0),
            (int) ($cache['misses'] ?? 0),
            ((float) ($cache['miss_rate'] ?? 0)) * 100,
            (int) ($cache['writes'] ?? 0),
        ));
        $output->writeln(sprintf(
            '<info>Layout:</info> handles=%d blocks=%d xml_files=%d warnings=%d',
            count(is_array($layout['handles'] ?? null) ? $layout['handles'] : []),
            (int) ($layout['block_count'] ?? 0),
            count(is_array($layout['xml_files'] ?? null) ? $layout['xml_files'] : []),
            count(is_array($layout['warnings'] ?? null) ? $layout['warnings'] : []),
        ));
        $output->writeln(sprintf(
            '<info>Logs:</info> %d, exceptions: %d, emails: %d',
            (int) ($logs['count'] ?? 0),
            (int) ($exceptions['count'] ?? 0),
            (int) ($emails['count'] ?? 0),
        ));

        $findingItems = is_array($findings['items'] ?? null) ? $findings['items'] : [];
        $output->writeln('');
        $output->writeln('<info>Findings (' . count($findingItems) . ')</info>');
        if ($findingItems === []) {
            $output->writeln('  none');
        }
        foreach ($findingItems as $finding) {
            $output->writeln(sprintf(
                '  [%s] %s: %s',
                (string) ($finding['severity'] ?? ''),
                (string) ($finding['id'] ?? ''),
                (string) ($finding['message'] ?? ''),
            ));
            if (!empty($finding['next_check'])) {
                $output->writeln('      next: ' . (string) $finding['next_check']);
            }
        }

        $groups = is_array($queries['repeated_groups'] ?? null) ? $queries['repeated_groups'] : [];
        if ($groups !== []) {
            $output->writeln('');
            $output->writeln('<info>Repeated query groups (' . count($groups) . ')</info>');
            foreach (array_slice($groups, 0, 10) as $group) {
                $output->writeln(sprintf(
                    '  %dx (%d value sets, %.2f ms total): %s',
                    (int) ($group['count'] ?? 0),
                    (int) ($group['distinct_values'] ?? $group['distinct_bindings'] ?? 0),
                    (float) ($group['total_duration_ms'] ?? 0),
                    substr((string) ($group['sql'] ?? $group['shape'] ?? ''), 0, 160),
                ));
            }
        }

        $items = is_array($queries['items'] ?? null) ? $queries['items'] : [];
        if ($items !== []) {
            $output->writeln('');
            $output->writeln('<info>Queries (first 20 of ' . count($items) . ')</info>');
            foreach (array_slice($items, 0, 20) as $query) {
                $output->writeln(sprintf(
                    '  #%d %.2f ms %s%s',
                    (int) ($query['seq'] ?? 0),
                    (float) ($query['duration_ms'] ?? 0),
                    substr((string) ($query['sql'] ?? ''), 0, 160),
                    !empty($query['error']) ? ' [ERROR: ' . (string) $query['error'] . ']' : '',
                ));
            }
        }

        return self::SUCCESS;
    }
}
