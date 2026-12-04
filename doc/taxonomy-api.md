# The taxonomy API

**What this is.** On an Exponential kernel with the API contract's operation catalogue (6.0.15 and later), eZ Tags adds
the feature set `taxonomy`: its tags as typed operations of the content REST API and of GraphQL, in the OpenAPI
document and the SDL, generated clients included (`@exponentialcms/api/taxonomy`). On an older kernel nothing changes.

| Operation | REST | GraphQL | What |
|---|---|---|---|
| `taxonomy.tag` | `GET /api/content/v1/taxonomy/tags/{tagId}` | `taxonomyTag` | a tag: parent, synonym of, keyword, depth, path, remote id, last change, children count, synonyms, translations |
| `taxonomy.tree` | `GET /api/content/v1/taxonomy/tree[?parentId=0&limit=&offset=]` | `taxonomyTree` | the main tags below a tag (0: the top tags), paged, with their children count: a lazy tree |
| `taxonomy.search` | `GET /api/content/v1/taxonomy/search?q=` | `taxonomySearch` | autocomplete: tags whose keyword, or a synonym's, starts with the text; a synonym match gives its main tag |
| `taxonomy.content` | `GET /api/content/v1/taxonomy/tags/{tagId}/content` | `taxonomyContent` | published content tagged with the tag that the requester may read, newest first |
| `taxonomy.related` | `GET /api/content/v1/taxonomy/related/{contentId}` | `taxonomyRelated` | content sharing tags with an item; a shared tag weighs 1 / log2(1 + items carrying it), so rare tags count more |

**Off by default.** eZ Tags registers the provider (`settings/rest.ini.append.php`); a siteaccess switches the set on:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=taxonomy
```

## Examples

```bash
curl -s -H 'Authorization: Bearer expk_...' 'https://www.example.com/api/content/v1/taxonomy/search?q=co'
```

```json
{"query":"co","items":[{"id":41,"keyword":"Cooking","matched":"Cooking","parentId":36,"pathKeywords":["Topics"]}]}
```

```graphql
{ taxonomyTree(parentId: 36, limit: 20) { total items { id keyword childrenCount } }
  taxonomyRelated(contentId: 99, limit: 3) { items { score sharedTags content { name urlAlias } } } }
```

## Permissions

Every operation needs `tags/read`. Grant it to the anonymous role for a public site (anonymous requests answer 401
without it). Content in `taxonomy.content` and `taxonomy.related` is listed only when the requester may read it and the
contract shows its class; `linked` in `taxonomy.content` counts every published item linked to the tag, before read
rights.

## Errors

| HTTP | `code` | When |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` | without `tags/read` |
| 404 | `not_found` | no such tag; no such content for the requester; or the set is off |

## Next

Writes (create, update, move, merge, synonyms, delete, under the eZ Tags policies), tag events (`tag.created`,
`tag.merged` ...) and tag suggestions through the Intelligence set follow.

## Tests

`php tests/eztagsapioperationstest.php` (without the kernel): descriptors and schemas, autocomplete over synonyms,
the weights of related content.
