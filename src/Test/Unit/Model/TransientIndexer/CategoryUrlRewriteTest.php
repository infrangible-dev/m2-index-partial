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
use Infrangible\Core\Helper\Category as CategoryHelper;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Model\TransientIndexer\CategoryUrlRewrite;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\CatalogUrlRewrite\Model\CategoryUrlRewriteGenerator;
use Magento\CatalogUrlRewrite\Model\Map\DatabaseMapPool;
use Magento\CatalogUrlRewrite\Observer\UrlRewriteHandler;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests rebuilding the URL rewrites of categories.
 */
class CategoryUrlRewriteTest extends TestCase
{
    /**
     * @return void
     * @throws Exception
     */
    public function testOnlyUsesTheStoresOfTheRootCategory(): void
    {
        // Magento adds the store of the category to its stores, the current store if the category has none
        $category = $this->getMockBuilder(Category::class)->disableOriginalConstructor()
            ->onlyMethods(['getStoreIds', 'getResource'])->getMock();
        $category->method('getResource')->willReturn($this->createStub(CategoryResource::class));
        $category->expects($this->once())->method('getStoreIds')->willReturnCallback(
            fn(): array => $category->getData('store_id') === 0 ? ['0'] : ['0', '1']
        );
        $category->setData(['level' => '2']);

        $categoryHelper = $this->createMock(CategoryHelper::class);
        $categoryHelper->expects($this->once())->method('loadCategory')->with(48)->willReturn($category);

        $indexer = new CategoryUrlRewrite(
            new Variables(),
            $this->createStub(Database::class),
            $this->createStub(Attribute::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(DatabaseMapPool::class),
            $this->createStub(UrlPersistInterface::class),
            $this->createStub(Stores::class),
            $categoryHelper,
            $this->createStub(CategoryUrlRewriteGenerator::class),
            $this->createStub(CategoryUrlPathGenerator::class),
            $this->createStub(UrlRewriteHandler::class)
        );

        $indexer->executeRow('48');
    }
}
