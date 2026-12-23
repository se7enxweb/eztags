<?php /* #?ini charset="utf-8"?

[ezjscServer]
FunctionList[]=ezjsctags
FunctionList[]=ezjsctagschildren

[ezjscServer_ezjsctags]
Class=ezjscTags

[ezjscServer_ezjsctagschildren]
Class=ezjscTagsChildren
# The children table of the tags admin: a user needs ezjscore/call with the function list
# ezjsctagschildren (FunctionList limitation). The Administrator role has it (all modules, all functions); grant it to
# other roles that manage tags in the admin (see doc/UPGRADE.md).
Functions[]=ezjsctagschildren
*/
