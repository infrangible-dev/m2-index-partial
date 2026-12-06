<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model;

use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Index;
use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Helper\Data;
use InvalidArgumentException;
use Magento\Catalog\Model\Indexer\Category\Flat\State as CategoryFlatState;
use Magento\Catalog\Model\Indexer\Product\Flat\State as ProductFlatState;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\StateInterface;
use Magento\Indexer\Model\Indexer;
use Magento\Indexer\Model\IndexerFactory;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Collects the entities whose indexes have to be updated, for example during an import, and updates the indexes for
 * these entities only. Indexes in the mode "Update by Schedule" are marked as invalid instead. Other modules can
 * change the indexes and entities in the event "infrangible_indexpartial_reindex_before".
 */
class Indexing
{
    /** @var string */
    public const EVENT_REINDEX_BEFORE = 'infrangible_indexpartial_reindex_before';

    /** @var string */
    public const EVENT_REINDEX_AFTER = 'infrangible_indexpartial_reindex_after';

    /** @var bool */
    private bool $test = false;

    /** @var array<string, array<int, array<int, array<string, mixed>>>> additional data by entity, store and index */
    private array $indexEvents = [];

    /**
     * @param Variables $variables
     * @param Stores $storeHelper
     * @param Index $indexHelper
     * @param Data $dataHelper
     * @param LoggerInterface $logging
     * @param ManagerInterface $eventManager
     * @param IndexerFactory $indexerFactory
     * @param CategoryFlatState $categoryFlatState
     * @param ProductFlatState $productFlatState
     */
    public function __construct(
        protected Variables $variables,
        protected Stores $storeHelper,
        protected Index $indexHelper,
        protected Data $dataHelper,
        protected LoggerInterface $logging,
        protected ManagerInterface $eventManager,
        protected IndexerFactory $indexerFactory,
        protected CategoryFlatState $categoryFlatState,
        protected ProductFlatState $productFlatState
    ) {
    }

    /**
     * Checks whether the indexes are only reported, not updated.
     *
     * @return bool
     */
    public function isTest(): bool
    {
        return $this->test;
    }

    /**
     * Sets whether the indexes are only reported, not updated.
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
     * Returns the collected entities: additional data by entity ID by store ID by index code.
     *
     * @return array<string, array<int, array<int, array<string, mixed>>>>
     */
    public function getIndexEvents(): array
    {
        return $this->indexEvents;
    }

    /**
     * Collects an entity whose index has to be updated, in all stores for the store ID 0.
     *
     * The additional data (for example the status of a product) is merged with the data collected before.
     *
     * @param string $code the code of the index, for example Data::PROCESS_CATALOG_PRODUCT_PRICE
     * @param int $entityId
     * @param int $storeId
     * @param array $additionalData
     * @phpstan-param array<string, mixed> $additionalData
     *
     * @return void
     * @throws InvalidArgumentException if the code, entity ID or store ID is invalid
     */
    public function addIndexEvent(string $code, int $entityId, int $storeId, array $additionalData = []): void
    {
        if ($code === '') {
            throw new InvalidArgumentException('Trying to add index event without any code');
        }

        if ($entityId < 1) {
            throw new InvalidArgumentException(
                sprintf(
                    'Trying to add index event with invalid entity id: %d for index with code: %s',
                    $entityId,
                    $code
                )
            );
        }

        if ($storeId < 0) {
            throw new InvalidArgumentException(
                sprintf(
                    'Trying to add index event with invalid store id: %d for index with code: %s and entity id: %d',
                    $storeId,
                    $code,
                    $entityId
                )
            );
        }

        if ($storeId === 0) {
            foreach ($this->storeHelper->getStores() as $store) {
                $this->addIndexEvent($code, $entityId, $this->variables->intValue($store->getId()), $additionalData);
            }

            return;
        }

        $this->indexEvents[$code][$storeId][$entityId] = array_merge(
            $this->indexEvents[$code][$storeId][$entityId] ?? [],
            $additionalData
        );
    }

    /**
     * Returns the codes of the indexes that are updated, in the order of the update.
     *
     * The flat indexes are only included if the flat catalog is enabled.
     *
     * @return list<string>
     */
    public function getIndexCodes(): array
    {
        $indexCodes = [
            Data::PROCESS_CATALOGINVENTORY_STOCK,
            Data::PROCESS_INVENTORY_STOCK,
            Data::PROCESS_CATALOG_PRODUCT_ATTRIBUTE,
            Data::PROCESS_CATALOG_CATEGORY_PRODUCT,
            Data::PROCESS_CATALOG_PRODUCT_CATEGORY,
            Data::PROCESS_CATALOG_PRODUCT_PRICE,
            Data::PROCESS_CATALOG_URL_REWRITE_CATEGORY,
            Data::PROCESS_CATALOG_URL_REWRITE_PRODUCT,
            Data::PROCESS_CATALOGSEARCH_FULLTEXT
        ];

        if ($this->productFlatState->isFlatEnabled()) {
            $indexCodes[] = Data::PROCESS_CATALOG_PRODUCT_FLAT;
        }

        if ($this->categoryFlatState->isFlatEnabled()) {
            $indexCodes[] = Data::PROCESS_CATALOG_CATEGORY_FLAT;
        }

        return $indexCodes;
    }

    /**
     * Updates the indexes for the collected entities and forgets them afterwards.
     *
     * @return void
     * @throws Throwable
     */
    public function reindex(): void
    {
        $indexCodes = $this->getIndexCodes();

        $reindex = new DataObject(['indexer' => $indexCodes, 'index_events' => $this->indexEvents]);

        $this->eventManager->dispatch(static::EVENT_REINDEX_BEFORE, ['reindex' => $reindex]);

        $indexCodes = $reindex->getData('indexer');
        $indexEvents = $reindex->getData('index_events');

        if (! is_array($indexCodes) || ! is_array($indexEvents)) {
            throw new UnexpectedValueException('The indexes or entities to update are no arrays');
        }

        foreach ($indexCodes as $code) {
            $code = $this->variables->stringValue($code);

            if (array_key_exists($code, $indexEvents) && is_array($indexEvents[$code])) {
                $this->reindexProcess($code, $indexEvents[$code]);
            }
        }

        $this->eventManager->dispatch(static::EVENT_REINDEX_AFTER, ['reindex' => $reindex]);

        $this->indexEvents = [];
    }

    /**
     * Updates one index for the given entities, or marks it as invalid in the mode "Update by Schedule".
     *
     * @param string $code
     * @param array $indexData additional data by entity ID by store ID
     * @phpstan-param array<int|string, mixed> $indexData
     *
     * @return void
     * @throws Throwable
     */
    protected function reindexProcess(string $code, array $indexData): void
    {
        $indexer = $this->getIndexerByCode($code);

        if ($indexer->isScheduled()) {
            $this->setIndexModeRequireReindex($indexer);

            return;
        }

        $partialIndexer = $this->dataHelper->getIndexer($indexer);

        if ($partialIndexer === null) {
            throw new UnexpectedValueException(sprintf('No partial indexer found for index with code: %s', $code));
        }

        $partialIndexer->setTest($this->isTest());
        $partialIndexer->prepareData($indexData);

        if (! $partialIndexer->shouldRunFullIndex()) {
            $partialIndexer->execute();
        } elseif (! $this->isTest()) {
            $this->indexHelper->runIndexProcess($indexer);
        }
    }

    /**
     * Marks an index in the mode "Update by Schedule" as invalid, so that the next cron run rebuilds it.
     *
     * @param Indexer $indexer
     *
     * @return void
     * @throws Throwable
     */
    protected function setIndexModeRequireReindex(Indexer $indexer): void
    {
        if ($indexer->getStatus() === StateInterface::STATUS_INVALID) {
            return;
        }

        $this->logging->info(
            sprintf('Setting index with name: %s to status: %s', $indexer->getId(), StateInterface::STATUS_INVALID)
        );

        if (! $this->isTest()) {
            $this->indexHelper->runIndexProcess($indexer);
        }
    }

    /**
     * Returns the indexer of an index, for the URL rewrites one that exists only at runtime.
     *
     * @param string $code
     *
     * @return Indexer
     * @throws InvalidArgumentException if there is no index with the code
     */
    public function getIndexerByCode(string $code): Indexer
    {
        $this->logging->debug(sprintf('Loading indexer with code: %s', $code));

        if ($this->dataHelper->isUrlRewriteIndex($code)) {
            return $this->dataHelper->createUrlRewriteIndexer($code);
        }

        $indexer = $this->indexerFactory->create();

        $indexer->load($code);

        return $indexer;
    }
}
