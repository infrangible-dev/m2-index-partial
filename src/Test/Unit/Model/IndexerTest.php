<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Test\Unit\Model;

use Infrangible\IndexPartial\Model\Indexer\Category\Product as CategoryProduct;
use Infrangible\IndexPartial\Model\Indexer\Product\Price;
use InvalidArgumentException;
use LogicException;
use Magento\Indexer\Model\Indexer as MagentoIndexer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests updating a Magento index for the prepared entities.
 */
class IndexerTest extends TestCase
{
    public function testUpdatesTheEntitiesOfAllStoresAtOnce(): void
    {
        $magentoIndexer = $this->createMock(MagentoIndexer::class);
        $magentoIndexer->expects($this->once())->method('reindexList')->with([7, 8, 9]);

        $indexer = new Price($this->createStub(LoggerInterface::class));
        $indexer->setIndexer($magentoIndexer);
        $indexer->prepareData([1 => [7 => [], 8 => ['status' => 1]], 2 => [8 => [], 9 => []]]);

        $this->assertFalse($indexer->shouldRunFullIndex());

        $indexer->execute();
    }

    public function testOnlyReportsInTestMode(): void
    {
        $magentoIndexer = $this->createMock(MagentoIndexer::class);
        $magentoIndexer->expects($this->never())->method('reindexList');

        $logging = $this->createMock(LoggerInterface::class);
        $logging->expects($this->once())->method('info')->with('Updated category product index for 1 category(ies)');

        $indexer = new CategoryProduct($logging);
        $indexer->setIndexer($magentoIndexer);
        $indexer->setTest();
        $indexer->prepareData([1 => [3 => []]]);
        $indexer->execute();
    }

    public function testRejectsEntityIdsThatAreNoNumbers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Price($this->createStub(LoggerInterface::class)))->prepareData([1 => ['sku' => []]]);
    }

    public function testRejectsEntitiesWithoutAdditionalData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Price($this->createStub(LoggerInterface::class)))->prepareData([1 => [7 => 'enabled']]);
    }

    public function testRequiresPreparedData(): void
    {
        $this->expectException(LogicException::class);

        (new Price($this->createStub(LoggerInterface::class)))->execute();
    }
}
