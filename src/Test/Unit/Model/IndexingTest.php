<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Test\Unit\Model;

use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Index;
use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Helper\Data;
use Infrangible\IndexPartial\Model\Indexer as PartialIndexer;
use Infrangible\IndexPartial\Model\Indexing;
use InvalidArgumentException;
use Magento\Catalog\Model\Indexer\Category\Flat\State as CategoryFlatState;
use Magento\Catalog\Model\Indexer\Product\Flat\State as ProductFlatState;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\StateInterface;
use Magento\Indexer\Model\Indexer;
use Magento\Indexer\Model\IndexerFactory;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tests collecting entities and updating their indexes.
 */
class IndexingTest extends TestCase
{
    /**
     * Returns the indexing for a shop with the stores 1 and 2.
     *
     * @param Index|null $indexHelper
     * @param Data|null $dataHelper
     * @param ManagerInterface|null $eventManager
     * @param Indexer|null $magentoIndexer the indexer that every index code loads
     *
     * @return Indexing
     */
    private function createIndexing(
        ?Index $indexHelper = null,
        ?Data $dataHelper = null,
        ?ManagerInterface $eventManager = null,
        ?Indexer $magentoIndexer = null
    ): Indexing {
        $stores = [];

        foreach (['1', '2'] as $storeId) {
            $store = $this->createStub(Store::class);
            $store->method('getId')->willReturn($storeId);
            $stores[] = $store;
        }

        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getStores')->willReturn($stores);

        $indexerFactory = $this->createStub(IndexerFactory::class);
        $indexerFactory->method('create')->willReturn($magentoIndexer ?? $this->createStub(Indexer::class));

        return new Indexing(
            new Variables(),
            $storeHelper,
            $indexHelper ?? $this->createStub(Index::class),
            $dataHelper ?? $this->createStub(Data::class),
            $this->createStub(LoggerInterface::class),
            $eventManager ?? $this->createStub(ManagerInterface::class),
            $indexerFactory,
            $this->createStub(CategoryFlatState::class),
            $this->createStub(ProductFlatState::class)
        );
    }

    /**
     * Returns a Magento indexer in the given mode and with the given status.
     *
     * @param bool $scheduled
     * @param string $status
     *
     * @return Indexer
     */
    private function createMagentoIndexer(bool $scheduled, string $status = StateInterface::STATUS_VALID): Indexer
    {
        $indexer = $this->createStub(Indexer::class);
        $indexer->method('isScheduled')->willReturn($scheduled);
        $indexer->method('getStatus')->willReturn($status);
        $indexer->method('getId')->willReturn('catalog_product_price');

        return $indexer;
    }

    public function testCollectsEntitiesPerStoreAndMergesTheirData(): void
    {
        $indexing = $this->createIndexing();

        $indexing->addIndexEvent('catalog_product_price', 7, 2, ['status' => 1]);
        $indexing->addIndexEvent('catalog_product_price', 7, 2, ['type' => 'simple']);
        $indexing->addIndexEvent('catalog_product_price', 8, 0);

        $this->assertSame(
            ['catalog_product_price' => [2 => [7 => ['status' => 1, 'type' => 'simple'], 8 => []], 1 => [8 => []]]],
            $indexing->getIndexEvents()
        );
    }

    public function testRejectsEntitiesWithoutValidId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createIndexing()->addIndexEvent('catalog_product_price', 0, 1);
    }

    public function testRejectsEntitiesWithoutIndex(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createIndexing()->addIndexEvent('', 7, 1);
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testUpdatesTheIndexForTheCollectedEntitiesAndForgetsThem(): void
    {
        $partialIndexer = $this->createMock(PartialIndexer::class);
        $partialIndexer->expects($this->once())->method('setTest')->with(false);
        $partialIndexer->expects($this->once())->method('prepareData')->with([1 => [7 => []]]);
        $partialIndexer->expects($this->once())->method('shouldRunFullIndex')->willReturn(false);
        $partialIndexer->expects($this->once())->method('execute');

        $dataHelper = $this->createStub(Data::class);
        $dataHelper->method('getIndexer')->willReturn($partialIndexer);

        $eventNames = [];

        $eventManager = $this->createMock(ManagerInterface::class);
        $eventManager->expects($this->exactly(2))->method('dispatch')->willReturnCallback(
            function (string $eventName) use (&$eventNames): void {
                $eventNames[] = $eventName;
            }
        );

        $indexing = $this->createIndexing(null, $dataHelper, $eventManager, $this->createMagentoIndexer(false));

        $indexing->addIndexEvent('catalog_product_price', 7, 1);
        $indexing->reindex();

        $this->assertSame([Indexing::EVENT_REINDEX_BEFORE, Indexing::EVENT_REINDEX_AFTER], $eventNames);
        $this->assertSame([], $indexing->getIndexEvents());
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testRunsAFullReindexAboveTheThreshold(): void
    {
        $partialIndexer = $this->createMock(PartialIndexer::class);
        $partialIndexer->expects($this->once())->method('shouldRunFullIndex')->willReturn(true);
        $partialIndexer->expects($this->never())->method('execute');

        $dataHelper = $this->createStub(Data::class);
        $dataHelper->method('getIndexer')->willReturn($partialIndexer);

        $magentoIndexer = $this->createMagentoIndexer(false);

        $indexHelper = $this->createMock(Index::class);
        $indexHelper->expects($this->once())->method('runIndexProcess')->with($magentoIndexer);

        $indexing = $this->createIndexing($indexHelper, $dataHelper, null, $magentoIndexer);

        $indexing->addIndexEvent('catalog_product_price', 7, 1);
        $indexing->reindex();
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testMarksScheduledIndexesAsInvalid(): void
    {
        $magentoIndexer = $this->createMagentoIndexer(true);

        $indexHelper = $this->createMock(Index::class);
        $indexHelper->expects($this->once())->method('runIndexProcess')->with($magentoIndexer);

        $dataHelper = $this->createMock(Data::class);
        $dataHelper->expects($this->never())->method('getIndexer');

        $indexing = $this->createIndexing($indexHelper, $dataHelper, null, $magentoIndexer);

        $indexing->addIndexEvent('catalog_product_price', 7, 1);
        $indexing->reindex();
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testChangesNothingInTestMode(): void
    {
        $partialIndexer = $this->createMock(PartialIndexer::class);
        $partialIndexer->expects($this->once())->method('setTest')->with(true);
        $partialIndexer->expects($this->once())->method('shouldRunFullIndex')->willReturn(true);

        $dataHelper = $this->createStub(Data::class);
        $dataHelper->method('getIndexer')->willReturn($partialIndexer);

        $indexHelper = $this->createMock(Index::class);
        $indexHelper->expects($this->never())->method('runIndexProcess');

        $indexing = $this->createIndexing($indexHelper, $dataHelper, null, $this->createMagentoIndexer(false));

        $indexing->setTest();
        $indexing->addIndexEvent('catalog_product_price', 7, 1);
        $indexing->reindex();
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testLeavesIndexesThatAreAlreadyInvalid(): void
    {
        $indexHelper = $this->createMock(Index::class);
        $indexHelper->expects($this->never())->method('runIndexProcess');

        $indexing = $this->createIndexing(
            $indexHelper,
            null,
            null,
            $this->createMagentoIndexer(true, StateInterface::STATUS_INVALID)
        );

        $indexing->addIndexEvent('catalog_product_price', 7, 1);
        $indexing->reindex();
    }
}
