<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Test\Unit\Helper;

use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Helper\Data;
use Infrangible\IndexPartial\Model\Indexer\Product\Price;
use Infrangible\IndexPartial\Model\TransientIndexer;
use Infrangible\IndexPartial\Model\TransientIndexer\CategoryUrlRewrite;
use Infrangible\IndexPartial\Model\TransientIndexerFactory;
use InvalidArgumentException;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use Magento\Indexer\Model\Indexer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Tests creating the indexers of the indexes.
 */
class DataTest extends TestCase
{
    /**
     * Returns the helper with the class configured for the index catalog_product_price and the given factories.
     *
     * @param string $className
     * @param ObjectManagerInterface|null $objectManager
     * @param TransientIndexerFactory|null $transientIndexerFactory
     *
     * @return Data
     */
    private function createHelper(
        string $className,
        ?ObjectManagerInterface $objectManager = null,
        ?TransientIndexerFactory $transientIndexerFactory = null
    ): Data {
        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getStoreConfig')->willReturnCallback(
            fn(string $path): ?string => $path === 'infrangible_indexpartial/indexer/catalog_product_price' ?
                $className : null
        );

        return new Data(
            $storeHelper,
            $objectManager ?? $this->createStub(ObjectManagerInterface::class),
            $transientIndexerFactory ?? $this->createStub(TransientIndexerFactory::class)
        );
    }

    /**
     * Returns a Magento indexer with the code.
     *
     * @param string $code
     *
     * @return Indexer
     */
    private function createMagentoIndexer(string $code): Indexer
    {
        $indexer = $this->createStub(Indexer::class);
        $indexer->method('getId')->willReturn($code);

        return $indexer;
    }

    public function testCreatesTheConfiguredIndexer(): void
    {
        $price = new Price($this->createStub(LoggerInterface::class));

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())->method('create')->with(Price::class)->willReturn($price);

        $magentoIndexer = $this->createMagentoIndexer('catalog_product_price');

        $this->assertSame(
            $price,
            $this->createHelper(Price::class, $objectManager)->getIndexer($magentoIndexer)
        );
        $this->assertSame($magentoIndexer, $price->getIndexer());
    }

    public function testReturnsNoIndexerForIndexesWithoutConfiguration(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('create');

        $this->assertNull(
            $this->createHelper(Price::class, $objectManager)->getIndexer($this->createMagentoIndexer('customer_grid'))
        );
    }

    public function testRejectsConfiguredClassesThatAreNoIndexers(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn(new DataObject());

        $this->expectException(UnexpectedValueException::class);

        $this->createHelper(DataObject::class, $objectManager)
            ->getIndexer($this->createMagentoIndexer('catalog_product_price'));
    }

    public function testCreatesTheIndexerOfTheCategoryUrlRewrites(): void
    {
        $transientIndexer = $this->createMock(TransientIndexer::class);
        $transientIndexer->expects($this->once())->method('setId')->with('catalog_url_category');
        $transientIndexer->expects($this->once())->method('setData')->with('action_class', CategoryUrlRewrite::class);

        $transientIndexerFactory = $this->createStub(TransientIndexerFactory::class);
        $transientIndexerFactory->method('create')->willReturn($transientIndexer);

        $this->assertSame(
            $transientIndexer,
            $this->createHelper('', null, $transientIndexerFactory)->createUrlRewriteIndexer('catalog_url_category')
        );
    }

    public function testCreatesUrlRewriteIndexersOnlyForUrlRewrites(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createHelper('')->createUrlRewriteIndexer('catalog_product_price');
    }
}
