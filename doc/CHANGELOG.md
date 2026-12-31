# eZ Tags extension changelog

## 2.4.40 (2026-12-31)

* Fixed: The upgrade step for the language columns runs on DuckDB. DuckDB changes no column of a table with indexes, so
  the step of 2.4.39 stopped with "Cannot alter entry" and a new installation ended with a failed migration. The step
  now drops the indexes of the table, widens the columns and makes the same indexes again. It writes them down first,
  so an error or a killed process loses none: the next run makes them again.
* Added: With DuckDB 1.x, on a kernel whose driver cannot repair the file, the step starts only when
  `[UpgradeSettings] DuckDBFileIsCopied=enabled` in eztags.ini says that the database file was copied: DuckDB 1.5 may
  not open its file again when the process is killed during the step. doc/UPGRADE.md tells how to open it then.
* Fixed: On SQL Server and MonetDB the step runs in a transaction too, so an error leaves the table as it was. On SQL
  Server a default constraint with a name of its own is no obstacle any more.

## 2.4.39 (2026-12-31)

* Added: Tags can be translated into the content languages beyond the 62nd, on a kernel that has them. Such a keyword is
  in eztags_keyword with its locale and language_id 0; the tables do not change. It counts when it is published, is
  found in fetches, the tree, the search, the autocomplete and the attribute filters, and can be removed like any other.
  The main translation of a tag is always in one of the 62: a tag typed in content of another language gets the keyword
  in the main language of the content too. Nothing changes on other kernels.
* Fixed: Tags work with all 62 content languages. eztags.main_language_id, eztags.language_mask and
  eztags_keyword.language_id were 32 bit columns, so a tag in the 31st language could not be stored. New installations
  have 64 bit columns; existing ones get them with `./console exp:upgrade`, or with
  `update/database/<mysql|postgresql>/2.4/eztags-dbupdate-2.4.38-to-2.4.39.sql`. Every value stays.

## 2.4.38 (2026-12-23)

* Fixed: The children table of the tags admin (ezjsctagschildren::tagsChildren) sorts only by the columns it shows
  (id, keyword, modified, ascending or descending); any other sort key sorts by keyword. The offset is never negative
  and one request returns at most 100 rows.
* Updated: The ezjscore server function ezjsctagschildren asks for the ezjscore/call policy with the function list
  ezjsctagschildren. The Administrator role has it; see doc/UPGRADE.md for other roles that manage tags.

## 2.4.37 (2026-12-05)

* Fixed: tests/eztagsapioperationstest.php declares its stand-in of expApiOperationProvider with eval, so the kernel's
  autoload generator no longer maps the interface to the script. On a kernel without the operation catalogue the first
  interface_exists( 'expApiOperationProvider' ) ran the script and ended the process, which stopped the PHPUnit runs of
  other extensions (cjw_newsletter's CI since 2.4.36).

## 2.4.36 (2026-12-04)

* Added: The feature set taxonomy of the Exponential API contract (doc/taxonomy-api.md): a tag with its path, synonyms
  and translations, a lazy tree, autocomplete over keywords and synonyms, tagged content and related content weighted by
  how rare the shared tags are, over REST and GraphQL. Needs tags/read; off until a siteaccess sets
  EnabledSetList[]=taxonomy; nothing changes on a kernel without the operation catalogue.

## 2.4.32 (2026-11-19)

* Fixed: The latest tags of the dashboard are the ten newest on MongoDB, instead of every tag: fetchList() on MongoDB read the count of a limit given as "length" only, and the dashboard asks with "limit".

## 2.4.31 (2026-10-29)

* Updated: Installs on PHP 7.4 (composer.json requires PHP 7.4 or later).

## 2.4.30 (2026-10-29)

* Updated: One copyright notice, Exponential Foundation and 7x.

## 2.4.29 (2026-10-29)

* Updated: The admin stylesheets use the shared admin tokens for weights, durations, radii, table headers and muted text, with the old values as fallbacks where a design has no tokens.

## 2.4.28 (2026-10-28)

* Added: Translations into 110 more languages: afr-ZA, aka-GH, amh-ET, ara-SA, arc-IQ, asm-IN, aze-AZ, bel-BY, ben-BD,
  bho-IN, bod-CN, bos-BA, bul-BG, cat-ES, ceb-PH, che-RU, chi-CN, chi-TW, ckb-IQ, cym-GB, dsb-DE, ell-GR, eng-AU,
  est-EE, eus-ES, fas-IR, fil-PH, fin-FI, ful-SN, gla-GB, gle-IE, glg-ES, guj-IN, hau-NG, haw-US, hin-IN, hun-HU,
  huy-IL, hye-AM, ibo-NG, ind-ID, isl-IS, jav-ID, jpn-JP, kal-GL, kan-IN, kat-GE, kaz-KZ, khm-KH, kik-KE, kin-RW,
  kir-KG, kor-KR, kur-TR, lao-LA, lav-LV, lin-CD, lit-LT, ltz-LU, lug-UG, mai-IN, mal-IN, mar-IN, mkd-MK, mlg-MG,
  mlt-MT, mon-MN, mri-NZ, msa-MY, mya-MM, nep-NP, ori-IN, orm-ET, pan-IN, pcm-NG, pnb-PK, por-PT, pus-AF, ron-RO,
  run-BI, rus-RU, ser-SR, sin-LK, slk-SK, slv-SI, sna-ZW, snd-PK, som-SO, sqi-AL, srp-RS, sun-ID, swa-KE, syr-IQ,
  tam-IN, tat-RU, tel-IN, tgk-TJ, tha-TH, tir-ET, tuk-TM, uig-CN, ukr-UA, urd-PK, uzb-UZ, vie-VN, wol-SN, xho-ZA,
  yid-US, yor-NG and zul-ZA.
* Updated: The eng-US, fre-FR and ger-DE translations are complete.

## 2.4.27 (2026-10-26)

* Updated: The admin scripts move to ClassicBackendJavaScriptList, admin4 loads no jQuery for eztags, from ekked's
  pull request #5.
* Updated: The tag field, the tag picker, the tag trees and the children table run in admin4 without jQuery, from
  ekked's pull request #3.
* Fixed: Translations that contradicted their language guide: wrong meanings, glossary breaches, forms of address,
  typos and English left in the text, from ekked's pull request #4.
* Fixed: The backdrop of admin4's tag picker darkens the page in the dark mode too.

## 2.4.26 (2026-10-24)

* `composer.json` also replaces `se7enxweb/eztags-ls`, this extension's old package name, which is abandoned on
  Packagist with `se7enxweb/eztags` as its replacement. A project that still requires the old name resolves to this
  package alone, and the abandoned name stays out of `composer.lock`, so `composer audit` has nothing to report.
* `ezinfo.php` and `extension.xml` state version 2.4.26. No code, setting or database change.

## 2.4.25 (2026-10-24)

* `composer.json` replaces `ezsystems/eztags-ls`. Both packages install into `extension/eztags`; a project that
  required this package (Exponential 6.0.15 does) and also pulled `ezsystems/eztags-ls` (site-legacy-bundle 2.0.0
  and 2.1.0 do) got both, the second unpacked over the first. The mix of 2.3 and 2.4 files broke the tags tree
  menu of the admin (500) and sent `MOD()` to the database, which SQLite does not know, so editing content with
  a tags field failed there. Composer now takes this package for every `ezsystems/eztags-ls` constraint up to
  its own version and installs one copy.

## 2.4.24 (2026-10-21)

* The Tags tab of the administration shows an icon: `[Topmenu_eztags]` in `settings/menu.ini.append.php` sets
  `Icon=tags`, which the admin4 design draws before the tab's name (a name of design.ini `[AdminDesignSettings]
  IconList[]`). Designs that draw no icons ignore it.
* `README.md` is a complete guide: what the extension does, requirements, installation with Composer and by hand,
  every setting of `eztags.ini`, the admin tab, the datatype's class options, the fetch functions, attribute
  filters (including `TagsAttributeAndMultipleFilter` and `TagsTreeAttributeFilter`), template operators and the
  `taglink` custom tag with examples, the policy functions, the ezkeyword converter, upgrading, known limits and
  troubleshooting.
* `composer.json` has keywords, the homepage, issue and source links, requires PHP 8.0 or later, suggests
  se7enxweb/ezfind, names 7x as maintainer, sets `installer-name` and aliases dev-master to 2.4.x-dev.
  `ezinfo.php` has a `public static info()`, and `ezinfo.php` and `extension.xml` state version 2.4.24.

The changes between 2.2.2 and 2.4.23 are in the commit history and in the release notes on
https://github.com/se7enxweb/eztags/releases.

## 2.2.2 (11.01.2018)

* Fix error in the logs for tag suggestions (Thanks Gaetano Giunta)

## 2.2.1 (31.10.2016)

* Fix a bug in tree view when publishing content for the first time with new tags (thanks Hrvoje Knežević)

## 2.2 (24.08.2016)

* Respect the subtree limit when returning tag suggestions (thanks Peter Keung)
* Added a new extended attribute filter that allows tag path filtering (thanks Thiago Campos Viana)
* Tie top menu link display to dashboard permissions (thanks Peter Keung)
* Fix fatal MySQL error when using eztagcloud operator (thanks Donat Fritschy)
* Add config to control the type of tag autocomplete (only start or any part of tag keyword) (thanks Thiago Campos Viana)
* Space is now allowed in tag filter input field in edit interface
* Autocomplete dropdown now closes when focus is lost on tag filter input field

## 2.1 (24.03.2016)

* Replaced "Show dropdown instead of autocomplete" class attribute edit option with "Edit view", to select from possible edit views when editing content
* Implemented tree view in edit interface for `eztags` object attribute
* Various bug fixes

## 2.0.2 (21.09.2015)

* Fix "More actions" button in admin interface not working (thanks @BornaP)

## 2.0.1 (17.07.2015)

* Add `idx_` prefix to indexes in sql schema (thanks @wizhippo)

## 2.0 (16.07.2015)

* Multilanguage support for tags!
* Whole core is updated to work with multilingual tags. That means fetches, attribute filter, modules... Everything!
* New administration interface! Specially created to behave & look exactly like the rest of admin interface of eZ Publish
* eZ Tags cloud over Solr! You can now use Solr to create a cloud of your tags
* New attribute, `related_objects_count` is available in eZ Tags attribute content in templates
* New `tag_icon` template operator available to simplify fetching of tag icons
* tags/tag fetch now supports fetching an array of tags, just transfer the array of IDs to tag_id parameter
* Implemented `tags/tag_by_url` fetch to fetch the tag by its URL (e.g. `eZ Publish/Extensions/eZ Tags`)
* Added a dedicated Solr indexing handler that indexes much more data from eZ Tags attributes
* Added a second extended attribute filter that filters objects that have ALL (as oposed to ANY in the original extended filter) of the specified tags
* Added a third extended attribute filter that filters objects that have ALL of the specified tag groups, matching ANY tag within a tag group (thanks Peter Keung)
* Add inline custom tag for linking to a tag in ezxml datatype
* New translations
* Various bug fixes and optimizations

## 1.4.2 (17.05.2015)

* Fix mincount facet parameter (thanks to Peter Keung)
* Fix suggest feature when there are multiple existing selected tags (thanks to Peter Keung)
* Add `idx_` prefix to indexes in sql schema (thanks @wizhippo)

## 1.4.1 (04.05.2015)

* Add PostgreSQL schema (thanks to Ramna & Brookings Consulting)

## 1.4.0 (20.04.2015)

* Add tags reordering support in attribute edit interface (thanks to Thiago Campos Viana)
* Add tags tree menu to datatype edit view
* Various bug fixes and enhancements

## 1.3.0 (12.05.2014)

* Add user docs compiled from blog posts on https://netgen.io/blog
* Added usage docs
* Added `related_objects_count` attribute for tag object
* Added ability to fetch tags based on their remote ID (thanks Maury Mathieu)
* Disabled `[Icons]/IconMap` by default in `eztags.ini`
* Updated translations (Polish, French, German)
* Call event filters when adding synonymas and tags from content (thanks Benjamin Choquet)
* Call event filters when editing and deleting synonyms (thanks Benjamin Choquet)
* `eztags` attribute view template now sets keywords persistent variable (thanks Patrick Allaert)
* Added ability for `fetchByParentId` and `getChildren()` to support `$offset` and `$limit` for large datasets (thanks David Sayre)
* Various bug fixes and enhancements

## 1.2.3 (12.05.2014)

* Add `composer.json` file to allow installation through Composer
* Updated Polish translations

## 1.2.2 (12.01.2012)

* Fix regression in ezpEvent hooks that could cause fatal errors in certain situations
* Remote ID support for eZ Tags (thanks [Benjamin Choquet](/bchoquet-heliopsis))
* Option to replace tag synonyms with main tag IDs when indexing (thanks [Benjamin Choquet](/bchoquet-heliopsis))
* Wildcard searching in tags/tags_by_keyword fetch (thanks [Sander van den Akker](/svda))
* Various bug fixes

## 1.2.1 (22.12.2011)

* Updated ezpEvent hooks to be compatible with Smart Tags extension

## 1.2 (07.09.2011)

* Added script that can convert ezkeyword attributes to eztags attributes
* Added support for class attribute serialization (thanks [Heliopsis](/heliopsis))
* eztags datatype content now contains tags attribute to easily fetch all tags added to object attribute
* fromString method in datatype is now more robust, due to certain conditions that could lead to deleting all existing tags from attribute when importing
* Minor cosmetic changes in tags/id view in admin interface
* tags/id view in admin interface now also contains latest tags table, just as tags/dashboard
* tags/id in admin interface now contains list of all child tags at the bottom of the page
* Transferred "hide root tag" option from INI setting to class attribute setting
* eztags datatype can now be configured to set the max number of tags that can be added to the attribute
* Added paging support in tags/view view
* Attribute filter now supports tag_id parameter as array of integers
* Few internal optimisations when editing and displaying tags
* Couple of small bug fixes (thanks [Heliopsis](/heliopsis))

## 1.1 (13.06.2011)

* New fetches (tags/list, tags/list_count, tags/tree, tags/tree_count)
* Added depth database column to eztags table to support the new fetches
* Renamed two existing fetches to better suit the naming scheme. IMPORTANT: This is a breaking change, see [doc/bc/1.1/CHANGES-1.1.md](/doc/bc/1.1/CHANGES-1.1.md) for more details!
* tags/object_by_keyword, along with the new name, now returns all fetched tags. IMPORTANT: This is a breaking change, see [doc/bc/1.1/CHANGES-1.1.md](/doc/bc/1.1/CHANGES-1.1.md) for more details!

## 1.0.1 (18.04.2011)

* Bug fix: Tag icons in tree menu did not work well with the override system (thanks [Jérôme Vieilledent](/lolautruche))

## 1.0 (04.04.2011)

* Initial release
