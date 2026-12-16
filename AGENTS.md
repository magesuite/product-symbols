# MageSuite_ProductSymbols

## Overview

- Module: `MageSuite_ProductSymbols`
- Namespace: `MageSuite\ProductSymbols`
- Package: `creativestyle/magesuite-product-symbols`
- GitLab repo: `magesuite/product-symbols`
- Project: reusable MageSuite module
- Depends on (`module.xml` declares only `Magento_Catalog`, `Magento_Eav`):
  - `Magento_Rule`, `Magento_CatalogRule` (not declared): symbol conditions (`Symbol` extends `Magento\Rule\Model\AbstractModel`, conditions applied to product collections in the indexer)
  - `Magento_SalesRule` (not declared): the conditions fieldset loads new rows from `sales_rule/promo_quote/newConditionHtml`
  - `Magento_Cms` (not declared): CMS block per symbol
  - `MageSuite_ContentConstructorAdmin` (not declared): CSS/JS on the edit pages
  - `MageSuite_ThemeHelpers` (not declared): `Block\Icon` in `symbols/group.phtml`
  - `creativestyle/magesuite-performance-preload` (composer): sets `origins_from_collection` on products, used for preloading index data
- Admin: menu Catalog → Inventory → "Product Symbols" (`symbol/grid/symbol`) and "Product Symbol Groups" (`symbol/grid/group`); admin front name `symbol`
- Admin config: MageSuite tab, section `product_symbols` (default scope only)
- ACL: `MageSuite_ProductSymbols::config` with children `::symbol`, `::symbol_edit`, `::symbol_save`, `::symbol_delete`, `::group`, `::group_edit`, `::group_save`, `::group_delete`; menu items use `Magento_Backend::content`
- Config reader: `Helper/Configuration.php`

## Summary

Lets merchants define product symbols (name, icon, short and long description, CMS block, sort order, store-scoped EAV entity `product_symbol`), group them, and show them on the storefront. Symbols reach a product either by manual assignment in a per-group product multiselect attribute or by catalog-rule-like conditions, evaluated through the `symbol_to_product` indexer. The PDP gets a "Product Showcase" tab with the CMS blocks of all matching symbols; the symbol list block (`Block/Symbol/Group.php`) is placed by projects. SVG icons can be inlined.

## Features

### 1. Symbol entity and admin

- Entry: controllers `Controller/Adminhtml/Symbol/*` and `Grid/Symbol.php`; UI form `view/adminhtml/ui_component/symbol_edit_form.xml` (data provider `Model/Symbol/SymbolDataProvider.php`, store switcher); legacy grid in `view/adminhtml/layout/symbol_grid_symbol.xml`
- Save flow: `Controller/Adminhtml/Symbol/Save.php` → `Model/Symbol/Processor/Save.php` → `Model/SymbolRepository.php` → `Model/ResourceModel/Symbol.php` (custom `save()`)
- DB: `product_symbol_entity` + `_int`, `_text`, `_varchar` (declarative); attributes installed by `Setup/SymbolSetup.php` and `Setup/Patch/Data/*` (`is_enabled`, `symbol_name`, `symbol_icon`, `symbol_short_description`, `symbol_description`, `symbol_groups`, `cms_block_identifier`, `sort_order`, global `conditions_serialized`)
- Logic:
  - store scope uses `use_config.<field>` checkboxes; on a store view only unchecked fields are saved, the others are deleted for that store
  - conditions are saved only on the default scope; the conditions fieldset is hidden on store scope (`Ui/Component/Form/SerializedConditionVisibility.php`, IPET-1866)
  - icon upload `symbol/symbol/upload` → `Model/Symbol/Processor/Upload.php` into `pub/media/symbol/`
- Gotchas:
  - `ResourceModel\Symbol::save()` bypasses the EAV save for existing symbols and writes values one by one; `afterSave()` is called by hand
  - `SymbolRepository::getById()` keeps instances per symbol/store for the request (`ResetAfterRequestInterface`)
  - the upload processor allows only `Upload::ALLOWED_EXTENSIONS` (jpg, jpeg, gif, png, svg); SVG content is not sanitised, and with `should_display_svg_inline` it is inlined into the storefront HTML
  - in the base64 (API) path the extension is taken from the validated image MIME type, never from the file name sent by the client
  - the whitelisting virtual type `MageSuite\ProductSymbols\SymbolIconUpload` in `etc/di.xml` is not wired to anything

### 2. Symbol groups and product assignment (MGS-5096)

- Entry: controllers `Controller/Adminhtml/Group/*`, `Grid/Group.php`; UI form `group_edit_form.xml` (`Model/Group/GroupDataProvider.php`); `Model/GroupRepository.php`
- DB: `product_symbol_group` (`group_name`, `group_code`, `ignore_product_assignment`), `product_group_to_symbol_relation`
- Logic:
  - saving a group creates a product EAV attribute with code = `group_code` (multiselect, source `Model/Source/SymbolList.php`, attribute group "Symbol Groups"); deleting the group removes the attribute
  - `group_code` is editable only on creation; codes must be unique
  - symbol ↔ group relation is rewritten from `symbol_groups` on every symbol save; deleting a symbol removes its ID from the product attribute values (`catalog_product_entity_varchar`) and the relation rows
  - `ignore_product_assignment` shows all symbols of the group regardless of the product value; plugin `Plugin/Catalog/Ui/DataProvider/Product/Form/ProductDataProvider/DisableSymbolGroupsWithIgnoreFlag.php` (`afterGetMeta`, adminhtml, sortOrder 10) disables that field in the product form
- Gotchas:
  - renaming a group code is impossible by design: the code is the product attribute code

### 3. Conditions and the `symbol_to_product` indexer (RK-1055, MGS-5634, MGS-5599, MGS-5261, KRA-1249)

- Entry: `etc/indexer.xml` / `etc/mview.xml` → `Model/Indexer/SymbolToProduct.php`; `Model/Indexer/Product/Action/Full.php` (parallel per store via `ProcessManager`, replica table + `ActiveTableSwitcher`), `Action/Rows.php` (temporary tables per store); conditions classes `Model/Symbol/Condition/Combine.php`, `Product.php`
- Config: `product_symbols/general/indexing_is_enabled`, default `1` (config.xml only, no admin field)
- DB: `symbol_to_product_index`, `symbol_to_product_index_replica` (`product_id`, `symbol_id`, `store_id`)
- Logic:
  - only enabled symbols with conditions are indexed, per store view; enabled products only; a store without such symbols gets its rows deleted (MGS-5599)
  - `Symbol::validate($product)` uses the index when indexing is on, the symbol has conditions and the product carries `symbols_from_index`; otherwise it validates the rule live
  - `Model/PreloadCalculatedSymbols.php` loads index rows for the whole product collection once (`origins_from_collection` from magesuite-performance-preload)
  - saving a symbol with conditions invalidates the indexer; batch size from `env.php` `indexer/batch_size/symbol_to_product`, default 1000
  - event `product_symbols_index_collection_before_load` lets projects filter the collection (RK-1414)
- Gotchas:
  - mview subscribes `catalog_product_entity*` with `entity_column="entity_id"`; behaviour on Adobe Commerce (`row_id`) is not verified
  - `Action/Rows::executeByDimensions()` calls `syncData()` with all entity IDs inside the per-chunk loop, so with more IDs than the batch size each chunk deletes the rows written by the previous chunks

### 4. Frontend output (RK-292, IPET-1716)

- Entry: PDP tab `symbol.cms` in `product.info.details` (`view/frontend/layout/catalog_product_view.xml`, template `product/view/cms.phtml`, view model `ViewModel/Symbol/CmsBlockList.php`); symbol list block `Block/Symbol/Group.php` + `ViewModel/Symbol/Group.php` + `symbols/group.phtml` (no layout here; added by projects with `included_groups` / `excluded_groups` / `css_class_identifier` data)
- Config: `product_symbols/general/should_display_svg_inline`, default `1`
- Logic:
  - CMS tab: CMS blocks of enabled symbols that validate for the product, ordered by symbol `sort_order`, filtered through the CMS block filter
  - group list: symbols assigned in the product's group attribute (or all with `ignore_product_assignment`), enabled and validating; shown only with icon and short description; results memoised per product and group set (HAKA-2152)
- Gotchas:
  - `group.phtml` outputs `symbol_description` and `symbol_short_description` without escaping (admin-entered HTML is intended)

## Dead code

- `Model/ResourceModel/Symbol/Attribute/Collection.php`: no caller found (checked PHP, XML, PHTML in `vendor/creativestyle` and `app/code`); refers to entity type `symbol` and a non-existent `symbol_eav_attribute_website` table
- `etc/di.xml` argument `imageUploader` for `Controller/Adminhtml/Symbol/Upload` points to a project-specific virtual type `Creativestyle\CustomizationIpetCatalog\PictogramImageUpload`; the constructor has no such parameter, so the argument is ignored. The virtual type `MageSuite\ProductSymbols\SymbolIconUpload` is unused
- `etc/di.xml` argument `viewModel` for `Block\Symbol\Group` is ignored (no such constructor parameter)

## Known inaccuracies

- Preference `Api\Data\SymbolImageInterface` → `Model\SymbolImage`, but the class lives in `Model/SymbolImages.php`, so PSR-4 autoloading cannot find it
- `etc/db_schema.xml`: the store foreign key of `product_symbol_entity_text` is declared with `table="product_symbol_entity_int"`
- Delete controllers (`Group/Delete`, `Symbol/Delete`) change state but implement `HttpGetActionInterface`; `Symbol/Edit`, `Save`, `Upload`, `Newsymbol` and `Grid/Symbol` implement neither HTTP interface
- `Test/Integration/Model/Indexer/SymbolToProduct.php` lacks the `Test` suffix, so PHPUnit does not run it; `PreloadCalculatedSymbolsTest` sits under `Plugin/…` although there is no such plugin anymore

## Tests

- Integration: `Test/Integration/` (group/symbol save and upload controllers, symbol model save/delete/validate/SVG flag, preloading)
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-product-symbols/Test/Integration/` (run as in `mgs-cli`)
- Not covered: rows indexer chunking, CMS block tab, group list view model
