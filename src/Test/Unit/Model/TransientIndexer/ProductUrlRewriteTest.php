<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Test\Unit\Model\TransientIndexer;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Attribute;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Product as ProductHelper;
use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Model\TransientIndexer\ProductUrlRewrite;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogUrlRewrite\Model\Map\DatabaseMapPool;
use Magento\CatalogUrlRewrite\Model\ProductUrlPathGenerator;
use Magento\CatalogUrlRewrite\Model\ProductUrlRewriteGenerator;
use Magento\Eav\Model\Entity\Attribute as EavAttribute;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Store\Model\Website;
use Magento\UrlRewrite\Model\Exception\UrlAlreadyExistsException;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests rebuilding the URL rewrites of products.
 */
class ProductUrlRewriteTest extends TestCase
{
    /** @var list<array<string, mixed>> the rows written into the attribute tables */
    private array $writtenRows = [];

    /**
     * Returns the indexer for the product 7 in the website 1 with the store 2, whose URL key is taken
     * "taken" times.
     *
     * @param Product $product
     * @param int $taken
     *
     * @return ProductUrlRewrite
     */
    private function createIndexer(Product $product, int $taken): ProductUrlRewrite
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $dbAdapter = $this->createStub(AdapterInterface::class);
        $dbAdapter->method('select')->willReturn($select);
        $dbAdapter->method('fetchRow')->willReturn(['value' => null]);
        $dbAdapter->method('insertOnDuplicate')->willReturnCallback(
            function (string $table, array $data): int {
                $this->writtenRows[] = $data;

                return 1;
            }
        );

        $databaseHelper = $this->createStub(Database::class);
        $databaseHelper->method('getDefaultConnection')->willReturn($dbAdapter);

        $attribute = $this->createStub(EavAttribute::class);
        $attribute->method('getBackendTable')->willReturn('catalog_product_entity_varchar');
        $attribute->method('getId')->willReturn('120');

        $attributeHelper = $this->createStub(Attribute::class);
        $attributeHelper->method('getAttribute')->willReturn($attribute);

        $urlPersist = $this->createMock(UrlPersistInterface::class);
        $urlPersist->expects($this->exactly($taken + 1))->method('replace')->willReturnCallback(
            function () use (&$taken): array {
                if ($taken-- > 0) {
                    throw new UrlAlreadyExistsException();
                }

                return [];
            }
        );

        $website = $this->createStub(Website::class);
        $website->method('getStoreIds')->willReturn(['2']);

        $storeHelper = $this->createStub(Stores::class);
        $storeHelper->method('getWebsite')->willReturn($website);

        $productHelper = $this->createStub(ProductHelper::class);
        $productHelper->method('loadProduct')->willReturn($product);

        $productResource = $this->createStub(ProductResource::class);
        $productResource->method('getWebsiteIdsByProductIds')->willReturn([7 => [1]]);

        $urlPathGenerator = $this->createStub(ProductUrlPathGenerator::class);
        $urlPathGenerator->method('getUrlKey')->willReturn('blue-shirt');
        $urlPathGenerator->method('getUrlPath')->willReturn('blue-shirt');

        $urlRewriteGenerator = $this->createStub(ProductUrlRewriteGenerator::class);
        $urlRewriteGenerator->method('generate')->willReturn([]);

        return new ProductUrlRewrite(
            new Variables(),
            $databaseHelper,
            $attributeHelper,
            $this->createStub(LoggerInterface::class),
            $this->createStub(DatabaseMapPool::class),
            $urlPersist,
            $storeHelper,
            $productHelper,
            $productResource,
            $urlRewriteGenerator,
            $urlPathGenerator
        );
    }

    /**
     * Returns a visible product 7 in the store 2 with the given URL key.
     *
     * @param string|null $urlKey
     *
     * @return Product
     */
    private function createProduct(?string $urlKey): Product
    {
        $product = $this->getMockBuilder(Product::class)->disableOriginalConstructor()
            ->onlyMethods(['isVisibleInSiteVisibility', 'getCategoryIds'])->getMock();
        $product->expects($this->once())->method('isVisibleInSiteVisibility')->willReturn(true);
        $product->method('getCategoryIds')->willReturn(['3']);
        $product->setData(['store_id' => '2', 'url_key' => $urlKey]);
        $product->setId(7);

        return $product;
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testWritesTheGeneratedUrlKeyAndPath(): void
    {
        $this->createIndexer($this->createProduct(null), 0)->executeRow('7');

        $this->assertSame(
            [
                ['attribute_id' => 120, 'store_id' => 2, 'entity_id' => 7, 'value' => 'blue-shirt'],
                ['attribute_id' => 120, 'store_id' => 2, 'entity_id' => 7, 'value' => 'blue-shirt']
            ],
            $this->writtenRows
        );
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAppendsANumberWhileTheUrlIsTaken(): void
    {
        $product = $this->createProduct('blue-shirt');

        $this->createIndexer($product, 2)->executeList([7]);

        $this->assertSame('blue-shirt-2', $product->getData('url_path'));
        $this->assertSame(
            [['attribute_id' => 120, 'store_id' => 2, 'entity_id' => 7, 'value' => 'blue-shirt-2']],
            $this->writtenRows
        );
    }
}
