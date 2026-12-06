<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Console\Script;

use Infrangible\IndexPartial\Model\Indexing;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Updates the given indexes for the given entities, in the given or all store views.
 */
class PartialIndexing extends IndexScript
{
    /**
     * @param Indexing $indexing
     */
    public function __construct(protected Indexing $indexing)
    {
    }

    /**
     * Updates the indexes.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     * @throws InvalidOptionException if an option has an invalid value
     * @throws Throwable
     */
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $codes = $this->getListOption($input, 'indexer');
        $entityIds = $this->getIdsOption($input, 'entity_id');
        $storeIds = $this->getIdsOption($input, 'store');

        if ($codes === [] || $entityIds === []) {
            throw new InvalidOptionException('The options indexer and entity_id need at least one value');
        }

        $unsupportedCodes = array_diff($codes, $this->indexing->getIndexCodes());

        if ($unsupportedCodes !== []) {
            throw new InvalidOptionException(
                sprintf(
                    'Unsupported index: %s (supported: %s)',
                    implode(', ', $unsupportedCodes),
                    implode(', ', $this->indexing->getIndexCodes())
                )
            );
        }

        foreach ($codes as $code) {
            foreach ($entityIds as $entityId) {
                foreach ($storeIds === [] ? [0] : $storeIds as $storeId) {
                    $this->indexing->addIndexEvent($code, $entityId, $storeId);
                }
            }
        }

        $startTime = microtime(true);

        $this->indexing->reindex();

        $this->writeDuration($output, 'Indexes have been rebuilt successfully', $startTime);

        return 0;
    }
}
