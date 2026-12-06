<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Test\Unit\Console\Script;

use Infrangible\IndexPartial\Console\Script\CategoryUrlRewrite;
use Infrangible\IndexPartial\Console\Script\PartialIndexing;
use Infrangible\IndexPartial\Console\Script\ProductUrlRewrite;
use Infrangible\IndexPartial\Helper\Data;
use Infrangible\IndexPartial\Model\Indexing;
use Infrangible\IndexPartial\Model\TransientIndexer;
use Magento\Framework\Indexer\ActionInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Tests the scripts of the commands.
 */
class ScriptTest extends TestCase
{
    /**
     * Returns an input with the options.
     *
     * @param array<string, string|null> $options
     *
     * @return InputInterface
     */
    private function createInput(array $options): InputInterface
    {
        $input = $this->createStub(InputInterface::class);
        $input->method('getOption')->willReturnCallback(fn(string $name): ?string => $options[$name] ?? null);

        return $input;
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testCollectsEveryEntityOfEveryIndexInTheStores(): void
    {
        $events = [];

        $indexing = $this->createMock(Indexing::class);
        $indexing->expects($this->exactly(4))->method('addIndexEvent')->willReturnCallback(
            function (string $code, int $entityId, int $storeId) use (&$events): void {
                $events[] = sprintf('%s/%d/%d', $code, $entityId, $storeId);
            }
        );
        $indexing->expects($this->once())->method('reindex');
        $indexing->method('getIndexCodes')->willReturn(['catalog_product_price', 'catalogsearch_fulltext']);

        $result = (new PartialIndexing($indexing))->execute(
            $this->createInput(['indexer' => 'catalog_product_price, catalogsearch_fulltext', 'entity_id' => '7,8']),
            $this->createStub(OutputInterface::class)
        );

        $this->assertSame(0, $result);
        $this->assertSame(
            [
                'catalog_product_price/7/0',
                'catalog_product_price/8/0',
                'catalogsearch_fulltext/7/0',
                'catalogsearch_fulltext/8/0'
            ],
            $events
        );
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testRejectsEntityIdsThatAreNoNumbers(): void
    {
        $indexing = $this->createMock(Indexing::class);
        $indexing->expects($this->never())->method('reindex');

        $this->expectException(InvalidOptionException::class);

        (new PartialIndexing($indexing))->execute(
            $this->createInput(['indexer' => 'catalog_product_price', 'entity_id' => '7', 'store' => 'default']),
            $this->createStub(OutputInterface::class)
        );
    }

    /**
     * @return void
     * @throws Throwable
     */
    public function testRejectsUnsupportedIndexes(): void
    {
        $indexing = $this->createMock(Indexing::class);
        $indexing->expects($this->never())->method('addIndexEvent');
        $indexing->method('getIndexCodes')->willReturn(['catalog_product_price']);

        $this->expectExceptionObject(
            new InvalidOptionException('Unsupported index: customer_grid (supported: catalog_product_price)')
        );

        (new PartialIndexing($indexing))->execute(
            $this->createInput(['indexer' => 'customer_grid', 'entity_id' => '7']),
            $this->createStub(OutputInterface::class)
        );
    }

    public function testRebuildsTheUrlRewritesOfTheGivenProducts(): void
    {
        $action = $this->createMock(ActionInterface::class);
        $action->expects($this->once())->method('executeList')->with([7, 8]);
        $action->expects($this->never())->method('executeFull');

        $indexer = $this->createStub(TransientIndexer::class);
        $indexer->method('getAction')->willReturn($action);

        $dataHelper = $this->createMock(Data::class);
        $dataHelper->expects($this->once())->method('createUrlRewriteIndexer')->with('catalog_url_product')
            ->willReturn($indexer);

        (new ProductUrlRewrite($dataHelper))->execute(
            $this->createInput(['product_id' => '7,8,7']),
            $this->createStub(OutputInterface::class)
        );
    }

    public function testRebuildsTheUrlRewritesOfAllCategoriesWithoutIds(): void
    {
        $action = $this->createMock(ActionInterface::class);
        $action->expects($this->once())->method('executeFull');

        $indexer = $this->createStub(TransientIndexer::class);
        $indexer->method('getAction')->willReturn($action);

        $dataHelper = $this->createMock(Data::class);
        $dataHelper->expects($this->once())->method('createUrlRewriteIndexer')->with('catalog_url_category')
            ->willReturn($indexer);

        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())->method('writeln')
            ->with($this->stringStartsWith('Category url rewrites have been rebuilt successfully in '));

        (new CategoryUrlRewrite($dataHelper))->execute($this->createInput([]), $output);
    }
}
