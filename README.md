# Infrangible Index Partial

Updates Magento's indexes and URL rewrites for single products or categories instead of the whole catalog, on the
command line or from import routines and other modules. Also writes German umlauts in generated URL keys as "ae",
"oe", "ue" and "ss".

## Commands

```bash
# update indexes for specific entities, in all store views or in the given ones
bin/magento indexer:partial-indexer --indexer catalog_product_price,catalogsearch_fulltext --entity_id 7,8 [--store 1,2]

# rebuild the URL rewrites of the given or all products
bin/magento indexer:url-rewrite:product [--product_id 7,8]

# rebuild the URL rewrites of the given or all categories, with the URL rewrites of the products in them
bin/magento indexer:url-rewrite:category [--category_id 3,4]
```

`indexer:partial-indexer` supports these indexes (the entity IDs are product IDs unless noted otherwise):

| Code                        | Index                                                        |
|-----------------------------|--------------------------------------------------------------|
| `cataloginventory_stock`    | Stock                                                        |
| `inventory`                 | Inventory (Magento Inventory)                                |
| `catalog_product_attribute` | Product EAV                                                  |
| `catalog_category_product`  | Category Products (category IDs)                             |
| `catalog_product_category`  | Product Categories                                           |
| `catalog_product_price`     | Product Price                                                |
| `catalog_url_category`      | URL rewrites of categories and their products (category IDs) |
| `catalog_url_product`       | URL rewrites of products                                     |
| `catalogsearch_fulltext`    | Catalog Search                                               |
| `catalog_product_flat`      | Product Flat Data, if the flat catalog is enabled            |
| `catalog_category_flat`     | Category Flat Data (category IDs), if enabled                |

Unknown codes are rejected with the list of supported ones. Indexes in the mode "Update by Schedule" are not updated
but marked as invalid, so that the next cron run rebuilds them.

## URL rewrites

The URL rewrites are rebuilt in every store view in which a product is visible or a category exists, that is the store
views with its root category (root categories have no URL). A missing URL key is generated from the name and saved. If a URL is already taken by another product or
category, a number is appended ("-1" up to "-10").

## Umlauts in URLs

German umlauts in URL keys that Magento generates from now on are written as "ae", "oe", "ue" and "ss" (for example
"Bürostühle" becomes "buerostuehle") instead of "a", "o" and "u". Existing URL keys stay as they are until they are
generated again.

## Use in code

`Infrangible\IndexPartial\Model\Indexing` collects the entities of, for example, an import and updates their indexes
at once:

```php
use Infrangible\IndexPartial\Helper\Data;

$indexing->addIndexEvent(Data::PROCESS_CATALOG_PRODUCT_PRICE, $productId, $storeId); // store 0: all store views
$indexing->addIndexEvent(Data::PROCESS_CATALOG_URL_REWRITE_PRODUCT, $productId, $storeId, ['status' => $status]);
$indexing->reindex();
```

`reindex()` updates the indexes in a fixed order and forgets the collected entities afterwards. With `setTest()`,
nothing is changed. Before and after, it dispatches the events `infrangible_indexpartial_reindex_before` and
`infrangible_indexpartial_reindex_after` with a data object `reindex` that holds the codes of the indexes (`indexer`)
and the collected entities (`index_events`); observers of the first event can change both.

The configuration `infrangible_indexpartial/indexer/<index code>` assigns a class to each index that extends
`Infrangible\IndexPartial\Model\Indexer`. Other modules can add indexes or replace classes there, for example to run a
full reindex from a number of entities on (`getFullIndexThreshold()`).

## Requirements

- Magento Open Source or Adobe Commerce 2.4.6 or newer
- PHP 8.1 or newer

## Installation

```bash
composer require infrangible/m2-index-partial
bin/magento module:enable Infrangible_IndexPartial
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

## License

Infrangible Index Partial is licensed under the MIT License - see the LICENSE file for details.
