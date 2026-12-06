# Architecture

## Boot

`inpsyde-search-replace.php` hooks `search_replace_load()` on `plugins_loaded`. It stops unless the request is in wp-admin and the user has `manage_options` (filter: `search_replace_access_capability`), then loads the Composer autoloader and wires every service by hand. There is no container.

```mermaid
flowchart LR
  boot[search_replace_load] --> PM[Page\Manager]
  boot --> FD[FileDownloader]
  PM --> BD[Page\BackupDatabase] & SR[Page\SearchReplace] & RD[Page\ReplaceDomain] & SI[Page\SqlImport]
  BD & SR & RD --> EX[Database\Exporter]
  SR --> RE[Database\Replace]
  SI --> IM[Database\Importer]
  EX & RE --> DM[Database\Manager]
  FD --> EX
  DM --> wpdb[(wpdb)]
  IM --> mysqli[(mysqli)]
```

## What each piece owns

| Class | Owns |
|---|---|
| `Page\Manager` | The Tools submenu and its tabs. Handles every POST: nonce, then the capability of the page being saved, then that page's `save()`. |
| `Page\*` | One tab each: reads its form, calls the database layer, renders the result. |
| `Database\Manager` | All reads through `wpdb`, and the list of tables this site may touch (`get_tables()`). |
| `Database\Replace` | Search and replace in place, page by page, keeping serialized values valid. |
| `Database\Exporter` | Writes a SQL dump to `get_temp_dir()`, optionally replacing values or the table prefix on the way, and records who owns the file. |
| `Database\Importer` | Runs an uploaded SQL file with `mysqli::multi_query()`. |
| `FileDownloader` | On `init`, serves a backup file to the user who asked for it, gzipped if asked. |

## Security rules

Each rule exists because a report showed what happens without it.

- **Nonce and capability on every POST.** `Page\Manager::save_page()` checks the capability of the page in the request, not the tab on screen, so a form cannot be posted to a page the user cannot open. The capability comes from the `insr-capability` filter, default `manage_options`.
- **Tables are an allowlist.** `Page\SearchReplace::selected_tables()` keeps only names returned by `Database\Manager::get_tables()`. On a multisite, a subsite gets only its own `wp_N_` tables; only the main site sees network tables such as the users table. Never build a table name from the request.
- **SQL import is a network operation.** It runs on the whole database, so on a multisite `Page\Manager` requires `manage_network_options` for it.
- **Backups belong to their creator.** `Database\Exporter` stores the owner (`blog id:user id`) in a site transient keyed by the file name, and `FileDownloader` refuses any other user or site. The file sits in a directory every site of a network shares, so the owner must be known for as long as the file exists, while it is written included.
- **No objects from stored data.** `Database\Replace::maybe_unserialize_safe()` calls `unserialize()` with `allowed_classes => false`, so a crafted value cannot instantiate a class. That option is why the plugin needs PHP 7 or later.

## Where files go

Backups are written to `get_temp_dir()` and stay there after the download. Their names start with `DB_NAME`; the download refuses anything with a path or not ending in `.sql`.
