# Die Taxonomie-API

**Worum es geht.** Auf einem Exponential-Kernel mit dem Operationskatalog des API-Vertrags (6.0.15 und später) fügt
eZ Tags den Bereich `taxonomy` hinzu: seine Tags als typisierte Operationen der Content-REST-API und von GraphQL, im
OpenAPI-Dokument und im SDL, generierte Clients eingeschlossen (`@exponentialcms/api/taxonomy`). Auf einem älteren
Kernel ändert sich nichts.

| Operation | REST | GraphQL | Was |
|---|---|---|---|
| `taxonomy.tag` | `GET /api/content/v1/taxonomy/tags/{tagId}` | `taxonomyTag` | ein Tag: Eltern, Synonym von, Schlüsselwort, Tiefe, Pfad, Remote-ID, letzte Änderung, Zahl der Kinder, Synonyme, Übersetzungen |
| `taxonomy.tree` | `GET /api/content/v1/taxonomy/tree[?parentId=0&limit=&offset=]` | `taxonomyTree` | die Haupt-Tags unter einem Tag (0: die obersten), seitenweise, mit Zahl der Kinder: ein Baum zum Nachladen |
| `taxonomy.search` | `GET /api/content/v1/taxonomy/search?q=` | `taxonomySearch` | Autovervollständigung: Tags, deren Schlüsselwort oder das eines Synonyms mit dem Text beginnt; ein Synonym liefert sein Haupt-Tag |
| `taxonomy.content` | `GET /api/content/v1/taxonomy/tags/{tagId}/content` | `taxonomyContent` | veröffentlichte Inhalte mit dem Tag, die der Anfragende lesen darf, neueste zuerst |
| `taxonomy.related` | `GET /api/content/v1/taxonomy/related/{contentId}` | `taxonomyRelated` | Inhalte mit gemeinsamen Tags; ein gemeinsames Tag wiegt 1 / log2(1 + Zahl seiner Inhalte), seltene Tags zählen mehr |

**Standardmäßig aus.** eZ Tags registriert den Anbieter (`settings/rest.ini.append.php`); ein Siteaccess schaltet den
Bereich ein:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=taxonomy
```

## Berechtigungen

Jede Operation braucht `tags/read`. Für eine öffentliche Site der anonymen Rolle geben (ohne antworten anonyme
Anfragen 401). Inhalte in `taxonomy.content` und `taxonomy.related` werden nur gelistet, wenn der Anfragende sie lesen
darf und der Vertrag ihre Klasse zeigt; `linked` in `taxonomy.content` zählt alle veröffentlichten Inhalte mit dem Tag,
vor den Leserechten.

## Fehler

| HTTP | `code` | Wann |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` | ohne `tags/read` |
| 404 | `not_found` | kein solches Tag; kein solcher Inhalt für den Anfragenden; oder der Bereich ist aus |

## Als Nächstes

Schreibende Operationen (anlegen, ändern, verschieben, zusammenführen, Synonyme, löschen, unter den Richtlinien von
eZ Tags), Tag-Ereignisse und Tag-Vorschläge über den Intelligence-Bereich folgen.

## Tests

`php tests/eztagsapioperationstest.php` (ohne Kernel).
