<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model;

use InvalidArgumentException;
use LogicException;
use Magento\Indexer\Model\Indexer as MagentoIndexer;
use Psr\Log\LoggerInterface;

/**
 * Updates one Magento index for the collected entities only. The subclasses name the index; the configuration
 * infrangible_indexpartial/indexer/<index code> assigns them to the indexes.
 */
abstract class Indexer
{
    /** @var int */
    public const NO_THRESHOLD = -1;

    /** @var MagentoIndexer|null */
    private ?MagentoIndexer $indexer = null;

    /** @var bool */
    private bool $test = false;

    /** @var array<int, array<int, array<string, mixed>>>|null additional data by store ID and entity ID */
    private ?array $indexData = null;

    /**
     * @param LoggerInterface $logging
     */
    public function __construct(protected LoggerInterface $logging)
    {
    }

    /**
     * Returns the Magento indexer of the index.
     *
     * @return MagentoIndexer
     * @throws LogicException if no indexer was set
     */
    public function getIndexer(): MagentoIndexer
    {
        if ($this->indexer === null) {
            throw new LogicException('No indexer defined');
        }

        return $this->indexer;
    }

    /**
     * Sets the Magento indexer of the index.
     *
     * @param MagentoIndexer $indexer
     *
     * @return void
     */
    public function setIndexer(MagentoIndexer $indexer): void
    {
        $this->indexer = $indexer;
    }

    /**
     * Checks whether the index is only reported, not updated.
     *
     * @return bool
     */
    public function isTest(): bool
    {
        return $this->test;
    }

    /**
     * Sets whether the index is only reported, not updated.
     *
     * @param bool $test
     *
     * @return void
     */
    public function setTest(bool $test = true): void
    {
        $this->test = $test;
    }

    /**
     * Sets the entities to index: additional data (for example the status of a product) by entity ID by store ID.
     *
     * @param array $indexData
     * @phpstan-param array<int|string, mixed> $indexData
     *
     * @return void
     * @throws InvalidArgumentException if the store IDs, entity IDs or additional data are invalid
     */
    public function prepareData(array $indexData): void
    {
        $preparedData = [];

        foreach ($indexData as $storeId => $entityData) {
            if (! is_int($storeId)) {
                throw new InvalidArgumentException(sprintf('Invalid store id: %s', $storeId));
            }

            if (! is_array($entityData)) {
                throw new InvalidArgumentException(sprintf('Invalid entity data for store with id: %d', $storeId));
            }

            foreach ($entityData as $entityId => $additionalData) {
                if (! is_int($entityId)) {
                    throw new InvalidArgumentException(
                        sprintf('Invalid entity id: %s in store with id: %d', $entityId, $storeId)
                    );
                }

                if (! is_array($additionalData)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'Invalid additional data for entity id: %d in store with id: %d',
                            $entityId,
                            $storeId
                        )
                    );
                }

                $preparedData[$storeId][$entityId] = $this->stringKeys($additionalData);
            }
        }

        $this->indexData = $preparedData;
    }

    /**
     * Returns the additional data of an entity with string keys, so that the data can be merged.
     *
     * @param array $additionalData
     * @phpstan-param array<int|string, mixed> $additionalData
     *
     * @return array<string, mixed>
     */
    private function stringKeys(array $additionalData): array
    {
        $result = [];

        foreach ($additionalData as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }

    /**
     * Returns the prepared entities.
     *
     * @return array<int, array<int, array<string, mixed>>> additional data by entity ID by store ID
     * @throws LogicException if no data was prepared
     */
    public function getIndexData(): array
    {
        if ($this->indexData === null) {
            throw new LogicException('No index data defined');
        }

        return $this->indexData;
    }

    /**
     * Checks whether there are so many entities that a full reindex is faster.
     *
     * @return bool
     * @throws LogicException if no data was prepared
     */
    public function shouldRunFullIndex(): bool
    {
        $fullIndexThreshold = $this->getFullIndexThreshold();

        return $fullIndexThreshold !== static::NO_THRESHOLD && count($this->getAllEntityIds()) > $fullIndexThreshold;
    }

    /**
     * Updates the index for the prepared entities.
     *
     * @return void
     * @throws LogicException if no data was prepared
     */
    public function execute(): void
    {
        $this->getIndexData();
        $this->performReindex();
    }

    /**
     * Returns the IDs of the prepared entities of all stores.
     *
     * @return list<int>
     * @throws LogicException if no data was prepared
     */
    public function getAllEntityIds(): array
    {
        $storeEntityIds = array_map('array_keys', $this->getIndexData());

        return array_values(array_unique(array_merge([], ...array_values($storeEntityIds))));
    }

    /**
     * Updates the index for the prepared entities, in all stores at once.
     *
     * @return void
     * @throws LogicException if no data was prepared
     */
    protected function performReindex(): void
    {
        $entityIds = $this->getAllEntityIds();

        $this->logging->debug(
            sprintf('Updating %s for %d %s', $this->getIndexName(), count($entityIds), $this->getEntityName())
        );

        if (! $this->isTest()) {
            // the action of the index needs the index structure, which only the indexer creates
            /** @noinspection PhpDeprecationInspection Magento runs partial reindexes of its indexes the same way */
            $this->getIndexer()->reindexList($entityIds);
        }

        $this->logging->info(
            sprintf('Updated %s for %d %s', $this->getIndexName(), count($entityIds), $this->getEntityName())
        );
    }

    /**
     * Returns the number of entities from which a full reindex runs instead, or NO_THRESHOLD.
     *
     * @return int
     */
    protected function getFullIndexThreshold(): int
    {
        return static::NO_THRESHOLD;
    }

    /**
     * Returns the name of the index for the log, for example "price index".
     *
     * @return string
     */
    abstract protected function getIndexName(): string;

    /**
     * Returns the name of the entities for the log.
     *
     * @return string
     */
    protected function getEntityName(): string
    {
        return 'product(s)';
    }
}
