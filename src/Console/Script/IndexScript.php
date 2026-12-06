<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Console\Script;

use Infrangible\Core\Console\Command\Script;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base of the scripts of the commands: reads lists of the options and reports the duration.
 */
abstract class IndexScript extends Script
{
    /**
     * Returns the values of an option with a list separated by comma, without empty values.
     *
     * @param InputInterface $input
     * @param string $name
     *
     * @return list<string>
     */
    protected function getListOption(InputInterface $input, string $name): array
    {
        $value = $input->getOption($name);

        if (! is_string($value)) {
            return [];
        }

        $values = array_filter(array_map('trim', explode(',', $value)), fn(string $item): bool => $item !== '');

        return array_values(array_unique($values));
    }

    /**
     * Returns the IDs of an option with a list separated by comma.
     *
     * @param InputInterface $input
     * @param string $name
     *
     * @return list<int>
     * @throws InvalidOptionException if a value is no ID
     */
    protected function getIdsOption(InputInterface $input, string $name): array
    {
        $ids = [];

        foreach ($this->getListOption($input, $name) as $value) {
            if (! preg_match('/^\d+$/', $value)) {
                throw new InvalidOptionException(sprintf('Invalid id: %s in option: %s', $value, $name));
            }

            $ids[] = (int)$value;
        }

        return $ids;
    }

    /**
     * Writes the message with the time since the start.
     *
     * @param OutputInterface $output
     * @param string $message
     * @param float $startTime the result of microtime(true) at the start
     *
     * @return void
     */
    protected function writeDuration(OutputInterface $output, string $message, float $startTime): void
    {
        $output->writeln(sprintf('%s in %s', $message, gmdate('H:i:s', (int)round(microtime(true) - $startTime))));
    }
}
