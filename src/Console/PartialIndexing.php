<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Console;

use Infrangible\Core\Console\Command\Command;
use Magento\Framework\App\Area;
use Symfony\Component\Console\Input\InputOption;

/**
 * The command indexer:partial-indexer, which updates indexes for single entities.
 */
class PartialIndexing extends Command
{
    /**
     * Returns the name of the command.
     *
     * @return string
     */
    protected function getCommandName(): string
    {
        return 'indexer:partial-indexer';
    }

    /**
     * Returns the description of the command.
     *
     * @return string
     */
    protected function getCommandDescription(): string
    {
        return 'Update indexes for specific entities only';
    }

    /**
     * Returns the options of the command.
     *
     * @return array
     * @phpstan-return array<InputOption>
     */
    protected function getCommandDefinition(): array
    {
        return [
            new InputOption('indexer', 'i', InputOption::VALUE_REQUIRED, 'Codes of the indexes, separated by comma'),
            new InputOption('entity_id', 'e', InputOption::VALUE_REQUIRED, 'IDs of the entities, separated by comma'),
            new InputOption(
                'store',
                's',
                InputOption::VALUE_OPTIONAL,
                'IDs of the store views, separated by comma (default: all)'
            )
        ];
    }

    /**
     * Returns the class name of the script that the command runs.
     *
     * @return string
     */
    protected function getClassName(): string
    {
        return Script\PartialIndexing::class;
    }

    /**
     * Returns the area that the script runs in.
     *
     * @return string
     */
    protected function getArea(): string
    {
        return Area::AREA_ADMINHTML;
    }
}
