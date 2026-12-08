# Changelog

## 3.0.1

### Fixed

- The URL rewrites of categories below another root category than the one of the default store view were also
  written in the default store view.

## 3.0.0

### Breaking changes

- Requires Magento 2.4.6 or newer and PHP 8.1 or newer. Older versions of Magento and PHP 7.1 to 8.0 are no longer
  supported; use version 2.x for these.
- Requires `infrangible/m2-foundation` 3.0 and `infrangible/m2-core` 5.0.
- The methods have native parameter and return types, and the constructors have changed; classes that extend them
  need the same types and arguments.
- `Infrangible\IndexPartial\Model\Indexer` updates the index itself; subclasses only name the index
  (`getIndexName()`) and can still override `performReindex()`. `getFullIndexThreshold()` is no longer abstract. The
  unused methods `getEntityWebsiteIds()`, `getWebsiteEntityIds()` and `getStoreEntitiesByStatus()` were removed.
- The event after reindexing is `infrangible_indexpartial_reindex_after` instead of
  `infrangible_indexpartial_reindex_reindex_after`.
- `Indexing::reindex()` forgets the collected entities afterwards, so that a second call does not update them again.
- Invalid entities throw an `InvalidArgumentException` instead of an `Exception`.
  `Indexing::setIndexModeRequireReindex()` is protected, and `Data::executePartialIndexer()` and
  `Data::executeFullIndexer()` were removed.
- The empty section "Index Partial" in the configuration was removed.

### Fixed

- An index that could not be loaded caused a type error; the error of Magento is shown instead.
- In test mode, indexes above their threshold were still rebuilt completely.
- A URL path that could not be generated caused a type error.
- The category URL rewrites were also generated for the root categories, which have no URL.
- A changed URL path of a category was written only after all categories, so the categories below it still got the old
  path.
- The log of the index `catalog_category_product` counted categories as products.

### Changed

- `indexer:partial-indexer` rejects unknown index codes instead of reporting success without doing anything, and
  the command options check that IDs are numbers.
- The module is loaded after the modules it uses, and it requires them in composer.json.
- Checks with PHPStan level 9, the Magento coding standard and unit tests on every push.
