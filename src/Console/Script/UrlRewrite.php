<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Console\Script;

use Infrangible\IndexPartial\Helper\Data;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rebuilds the URL rewrites of the given entities, or of all entities without IDs.
 */
abstract class UrlRewrite extends IndexScript
{
    /**
     * @param Data $dataHelper
     */
    public function __construct(protected Data $dataHelper)
    {
    }

    /**
     * Rebuilds the URL rewrites.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     * @throws InvalidOptionException if an ID is invalid
     */
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $startTime = microtime(true);

        $action = $this->dataHelper->createUrlRewriteIndexer($this->getIndexCode())->getAction();
        $entityIds = $this->getIdsOption($input, $this->getOptionName());

        if ($entityIds === []) {
            $action->executeFull();
        } else {
            $action->executeList($entityIds);
        }

        $this->writeDuration($output, $this->getMessage(), $startTime);

        return 0;
    }

    /**
     * Returns the code of the index: Data::PROCESS_CATALOG_URL_REWRITE_CATEGORY or ..._PRODUCT.
     *
     * @return string
     */
    abstract protected function getIndexCode(): string;

    /**
     * Returns the name of the option with the IDs.
     *
     * @return string
     */
    abstract protected function getOptionName(): string;

    /**
     * Returns the message after the URL rewrites are rebuilt.
     *
     * @return string
     */
    abstract protected function getMessage(): string;
}
