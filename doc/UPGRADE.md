# eZ Tags extension upgrade instructions

## Upgrade to 2.4.40

Nothing to do, unless 2.4.39 left a failed migration on DuckDB ("Cannot alter entry"). It changed nothing there. Run it
again with this version:

    ./console exp:migration:resume --apply

Should the step be killed on DuckDB, run it again: it makes the indexes again that are missing. Until then the table
`eztags_language_width` holds their definitions; do not remove it.

With DuckDB 1.x the step may refuse to start, because DuckDB 1.5 may not open its file again when the process is killed
during the step. Update DuckDB to 2.0, or stop the site, copy the database file and set this in
settings/override/eztags.ini.append.php:

    [UpgradeSettings]
    DuckDBFileIsCopied=enabled

If the file does not open any more ("Failure while replaying WAL file ... no default database set"), keep the `.wal`
file next to it. Start the `duckdb` program without a file and run:

    ATTACH '/path/to/the-file.duckdb' AS f;
    CHECKPOINT f;
    DETACH f;

The file opens again then, with all rows. Newer kernels do this by themselves.

Not tested: the step on SAP HANA, on SAP ASE and on databases reached only through ODBC. Make a copy of the database
before you run it there.

## Upgrade to 2.4.39

The language columns of the tag tables change from 32 to 64 bits, so tags work with all 62 content languages and not
only the first 30. The change keeps every value and can be made twice. A site with up to 30 languages works without it.

With Exponential 6.0.15 or later:

    ./console exp:upgrade --only=2.4.39-eztags-language-width --apply

With an earlier version, run the file of your database (SQLite, Oracle and MongoDB need nothing):

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/2.4/eztags-dbupdate-2.4.38-to-2.4.39.sql
    psql -U "user" -h "host" -f extension/eztags/update/database/postgresql/2.4/eztags-dbupdate-2.4.38-to-2.4.39.sql "database"

## Upgrade to 2.4.38

The children table of a tag in the admin (Tags tab, a tag's children) loads its rows through the ezjscore server
function `ezjsctagschildren`, which now asks for the `ezjscore/call` policy limited to that function. The
Administrator role has every policy and needs nothing. Any other role whose users manage tags in the admin
(an Editor role with `tags/*` policies, for example) needs one more policy, or the table stays empty:

* Module `ezjscore`, function `call`, limitation `FunctionList`: `ezjsctagschildren`

In the admin: Roles and policies, edit the role, New policy, ezjscore, call, then pick ezjsctagschildren from the
function list. Clear the INI and content caches after the upgrade.

## Upgrade from 2.1 to 2.2

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 2.0 to 2.1

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/2.1/eztags-dbupdate-2.0-to-2.1.sql

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.4 to 2.0

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/2.0/eztags-dbupdate-1.2.2-to-2.0.sql

Run the PHP upgrade script by using the following command from your eZ Publish root folder:

    php extension/eztags/update/common/scripts/2.0/initializetagtranslations.php --locale=cro-HR

Locale parameter in the above command will be used to set the main language of your existing tags, so make sure
you replace it with the value of your choice.

If you used a modified eZ Find Solr schema for tag suggestions, you must update it:

Starting from the original `schema.xml` that comes with eZ Find, add the following inside `<fields>` element and then restart Tomcat/Jetty:

    <field name="ezf_df_tags" type="lckeyword" indexed="true" stored="true" multiValued="true" termVectors="true"/>
    <field name="ezf_df_tag_ids" type="sint" indexed="true" stored="true" multiValued="true" termVectors="true"/>

Finally, clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.3 to 1.4

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/1.4/eztags-dbupdate-1.3-to-1.4.sql

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.2.2 to 1.3

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.2(.1) to 1.2.2

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/1.2/eztags-dbupdate-1.1-to-1.2.2.sql

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.1 to 1.2

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Clear all caches (from admin 'Setup' tab or from command line).




## Upgrade from 1.0 to 1.1

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/1.1/eztags-dbupdate-1.0-to-1.1.sql

Clear all caches (from admin 'Setup' tab or from command line).

Run PHP upgrade script from your eZ Publish root folder:

    php extension/eztags/update/common/scripts/updatetagsdepth.php

Read [doc/bc/1.1/CHANGES-1.1.md](/doc/bc/1.1/CHANGES-1.1.md) as there are some breaking changes introduced with eZ Tags 1.1 and update your templates accordingly




## Upgrade from 1.0beta/1.0alpha to 1.0

Unpack the downloaded package into the `extension` directory of your eZ Publish installation

Regenerate autoload array by running the following from your eZ Publish root folder

    php bin/php/ezpgenerateautoloads.php --extension

or go to Setup -> Extensions and click the "Regenerate autoload arrays" button

Run SQL upgrade script by using the following command from your eZ Publish root folder,
replacing `user`, `password`, `host` and `database` with correct values and removing double quotes

    mysql -u "user" -p"password" -h"host" "database" < extension/eztags/update/database/mysql/1.0/unstable/eztags-dbupdate-1.0beta-to-1.0.sql

Clear all caches (from admin 'Setup' tab or from command line).

Run PHP upgrade script from your eZ Publish root folder:

    php extension/eztags/update/common/scripts/updatetagspathstring.php
