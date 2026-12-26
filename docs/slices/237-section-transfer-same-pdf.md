<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 237 — the section transfer, completed to give the same PDF

Status: **coded** (237a to 237c), 237d is a list; the rehearsal is Eric's. Dependencies: 236 (the transfer), 223 (sections), the Media module, Media Helper (for the missing media), the Index module. Requested on 2026-12-26 by the infrastructure session ("Shared room") before the rollout 020; Eric said **go** with these choices: **missing media are added** (Media Helper gets a command), **associations that no longer exist on the source are removed by default**, **the whole index of the section is transported, not only what was made by hand** (changed by Eric on 2026-12-26, before 237c was coded), and the **rehearsal is done between testing and staging** by Eric (no session has access to a server).

## Why

After rollout 010 (tag `rollout-11`, otherguise `bd3e713`) the section of testing must give **the same PDF** on production (same posts, units, project and printer profile, media, associations, index). The only accepted differences are the addresses (so the QR codes). Testing and production come from one copy and then lived apart: **an id is reliable only for what existed at the synchronisation**; the same number can name two different objects created since. So nothing is matched by id alone.

## What 236 does not do yet

1. `media/illustrated-by` (post → attachment, qualified by `modes/mode` and `triples/position`) is not exported: the predicate filter is `books/`, `triples/`, and `SectionExporter::node()` does not know the entity type `mode`.
2. The import only adds relations.
3. A post is matched by guid only; a media by guid, then file, and a missing one is reported without blocking.
4. A media that exists on disk (Nextcloud mounted in uploads) but is not in the library cannot be registered.
5. The meta allow-list does not carry what the PDF needs (for example `wp_media_helper_date`).
6. `index/*` is left out.

## Slices

### 237a — posts and media matched with certainty, no import on a doubt (coded, automated tests only)

- **Posts**: the file carries `guid`, `slug` and `source_id` (already there) and the importer matches by guid, **checks** with slug and id. Rules: guid found → the post; guid not found → look at the slug of the same type and parent: **found with another guid → stop** (a different object has taken the name); nothing → create. When the guid finds a post whose slug differs, report it (a rename) and continue. A contradiction **stops the whole import before any write** (exit code non-zero), listed by `check` and `--dry-run`.
- **Media**: matched by the **path relative to uploads first** (`_wp_attached_file`), then by guid. A file that exists under the uploads directory but not in the library is **registered** (237a2, below) and its title, caption, alternative text, date and useful meta are applied from the file. A file that exists nowhere: `check` / `--dry-run` list it and **the real import refuses to start** (the attachments are references, a missing one cannot give the same PDF). `--allow-missing-media` is the explicit way to go on anyway (the report says so).
- The export carries for each attachment: `file`, `title`, `caption`, `alt`, `date`, `mime` and the allow-listed attachment meta.
- **237a2 — Media Helper** (coded, branch `claude/237a2-register-file-filter` of `evlist/wp-media-helper`, slice 053 there, **not merged, never tried on a real site**): the filter `wp_media_helper_register_file` (`apply_filters( 'wp_media_helper_register_file', 0, '<path relative to uploads>' )`) gives the attachment of a file or registers it through `AttachmentRegistrar::register` for the active source that owns it (no file is copied); 0 when the file is missing, escapes the uploads or belongs to no active source. The transfer asks `books_transfer_register_attachment` first, then this filter, so Otherguise does not depend on Media Helper. No command was added.
- The meta allow-list is revised from the `meta_left` of the export of the real section (Eric runs `export` on testing and sends the list).

### 237b — the associations of media, with their modes and ranks, and their removal (coded, automated tests only)

- The predicate filter also carries `media/`; `node()` knows the entity type `mode` (stored as `{type: "mode", slug}`); the qualifiers `modes/mode` and `triples/position` are kept.
- **Removal (by default)**: for each exported post, the associations `post → attachment` (and the other exported predicates) that exist on the target and **not in the file** are removed, **restricted to the predicates the file carries** (a predicate the file does not know is never touched). `--dry-run` lists them; the removed statements are written to a **journal file** (`--journal=<file>`, JSON, by default next to the import file) from which `wp otherguise books section restore-relations <journal>` puts them back. `--keep-extra` turns the removal off.
- A relation to a post or media that cannot be matched is reported (a missing media file makes the import refuse, as in 237a).
- As coded: the file carries `scope` (`predicates`: the prefixes exported, `books/`, `triples/`, `media/`, filter `books_transfer_predicates`; `qualifiers`: `modes/mode`, `triples/position`); a file without `scope` removes nothing. Removal looks only at the posts of the file, only at the predicates in scope (an `index/*` relation is never touched), and removes the qualifiers (modes, ranks) of a kept relation that the file does not give. The journal (`<file>.journal-<date>.json`, or `--journal=<file>`) holds guids, not ids; `restore-relations <journal> [--dry-run]` puts it back (idempotent). A relation whose end does not exist on the target when restoring is left out and listed.

### 237c — the whole index of the section

Eric's decision (2026-12-26): **all of the index** that concerns the posts of the section is transported, not only the manual part.

**What the index is made of** (read in the code, 2026-12-26): the topics are terms of `index_topic` (`TermTopics`: parent, name, term meta `_index_key` (several), `_index_kind`, `_index_status`, `_index_pin`, `_index_enrich`, `_index_kind_set_by_hand`, `_index_label_by_hand`); the motifs are terms of `index_designation` (`TermDesignations`: name = key, meta source, evidence, state, proposal, enrichment); and three kinds of statements: an **observation** `(post, index/observes, motif)` with the qualifiers `index/source`, `index/strength`, `index/via`, `index/visible`; an **assignment** `(motif, index/designates, topic)` with the qualifier `index/by` (`system`/`hand`); a **mention** `(post, index/mentions, topic)` with `index/source`, `index/strength`, `index/role`, `index/anchor`, `index/via`, `index/visible` (derived from the observations, or made by hand: source `hand`). The kinds (`index_kind`) are seeded by the plugin and are matched by slug, not transported.

**Design (to be coded)**
- **Module boundary**: Books must not name Index classes. The exporter fires the filter `books_transfer_blocks` (`$blocks = apply_filters( 'books_transfer_blocks', array(), $posts )`, `$posts` = guid => post id of the exported posts) and the importer the filter `books_transfer_import_block` (name, block, `$ids` guid => id, dry-run, report); the Index module answers both (`Index\Transfer\IndexTransfer`), a site without Index gets no block and ignores one it cannot read (reported).
- **Identities, never ids**: a **topic** is `{ keys[], label, kind, status, parent (the identity of the parent topic), pins[], enrich, kind_by_hand, label_by_hand }`, matched on the target by **any of its keys** (`Topics::with_key`): zero match → created, one match → updated, **two keys that find two different topics → a conflict that stops the import**. A **motif** is `{ key, source, evidence, state, proposal (a topic identity), enrichment }`, matched by key. The ancestors of every topic are in the block, parents first.
- **Statements** of the three kinds, for the exported posts (subject: the post by guid, or the motif by key), with all their qualifiers, objects named by identity; written by `triple()` (idempotent), a single-valued qualifier by `replace()`.
- **Removal by default**, as for the media (237b): what the target has for the exported posts (their observations and mentions) and the block has not is removed and journalled; `--keep-extra` keeps it. **Topics and motifs are never deleted** by an import (a topic may serve other posts); the assignments of the motifs of the file are brought in line (an assignment made by hand on the target for a motif of the file that the file assigns differently: reported as a divergence, the file wins, journalled).
- **Reading after the import**: a reading of a page re-derives the observations and mentions of **its** automatic sources and "never touches" what a hand assignment says (comment of `Designation\Assigner`). To verify in the code and to try on a real site: whether `Indexer`/`PagesJob`/`index sync` replace imported automatic observations (then the import is overwritten by the next reading of each page, and the result is the same only if the page gives the same signals); the import therefore also sets nothing that a reading would clean up, and the report says that the reading job should be **paused or run once** (`index pages`) before the comparison of the PDFs. Which of the two is right has to be decided with Eric after reading `Job\PagesService`.
- **Index options that change the rendering**: listed in 237d, copied or compared by the rollout script.
- `check` / `--dry-run` list the topics, motifs and statements that would be created, updated or removed and the conflicts.

**Decided by Eric (2026-12-26): the complete version** (automatic observations included).

**Coded (237c), automated tests only**
- Index: `Index\Transfer\IndexTransfer` (export, `resolve`, import, `restore`), `TopicsWriter` (topics parents first, motifs; the file wins on an existing topic; nothing is ever deleted) and `TransferWiring` (filters `books_transfer_blocks`, `books_transfer_import_block`, `books_transfer_restore_block`, registered in `Index\Module::boot()`).
- Books: the exporter puts `blocks.index` in the document; the importer first asks every block whether it can be read (`check`: two keys finding two topics = conflict, nothing is written, non-zero exit), writes the blocks after the posts, reports a block nobody answers (`blocks_unread`, not written), and the journal gets `blocks` (what the import removed: observations, mentions, assignments, by identity); `restore-relations` puts them back too.
- Reading by the page job: read in `Observations::sync()` — a reading rewrites **only the observations of its own source**, matched by motif, and converges on what the page says. With the same page content it gives the observations that were imported; it changes them only if the page differs. So no pause of the job is needed; running `wp otherguise index pages` once on the target is a way to check that the PDF does not move (to be tried by Eric; never tried on a real site).
- Not covered: topics and motifs the target has and the file has not stay (no deletion); an observation or mention of another post than the exported ones is never touched.

### 237d — what else changes the PDF (a list, not code)

Decided here: **no comparison command for now**. The list is built from the options and hooks found in the code (2026-12-26); each line says where the setting lives and what the rollout script should do: **compare** (read on both sites, stop on a difference) or **copy** (the value is part of what production must have). A value marked *address* may legitimately differ.

| Setting | Where | Effect on the PDF | Rollout |
|---|---|---|---|
| Page format and margins | option `books_page_format` | size and margins of every page | **compare**, copy if different |
| Renderer: wait, print media, retention | option `books_renderer` (slice 220) | when the page is considered ready, the media the page is printed with | **compare** (server address and site address: *address*, may differ) |
| Gotenberg version/configuration | the server itself, outside WordPress | fonts, pagination | **compare by hand** (not readable by the plugin) |
| Modes enabled | option `modes_settings` | without it `?mode=print` does nothing | **compare** |
| Modes, variants of templates, stylesheets of each mode | data of the Modes module (declared in the administration; hooks `modes_register_modes`, `modes_add_stylesheet`) | the print layout itself | **copy or compare**: not carried by the transfer; how they are stored was not read for this list, to be checked before the rollout |
| Default templates per type | option `modes_default_templates` | only the template a *new* post starts with: no effect on existing posts | ignore |
| Templates and template parts of the child theme | repository `wp-twenty-twenty-five-printable`, deployed by its own rollout tag | layout of every page | **compare the tag** on both sites |
| Items of the block `books/section-list` | option `books_list_items` + filter | which parts an editor may choose; the choice itself is in the post | **compare** |
| Wiki rules of the tree | option/meta `wiki_rules` | addresses and titles, if the PDF contains links to the tree | **compare** |
| Index sources and Wikidata class table | options `index_sources`, `index_wikidata_classes` | decide what a *re-reading* of the pages derives; the transported index itself is not affected | **compare** (only matters if the reading job runs) |
| Index kinds | terms of `index_kind`, seeded by the plugin | the kind of a topic is matched by slug | **compare** that the same plugin version runs |
| Merged topics ignored | option `index_not_duplicates` | only proposals of merges | ignore |
| Plugin and theme versions, Media Helper version | tags `rollout-N` | everything | **compare** (the rollout already tags them) |
| Fonts, images and stylesheets files | uploads and theme files | rendering | covered by the media transfer only for attachments; theme files by the theme tag |

Not read and therefore **not in the list**: options of the Media module and of Media Helper that change image sizes or captions in the page, the registered image sizes of the theme, and any option of a third-party plugin (cache, optimisation) that rewrites the HTML before Gotenberg reads it. The comparison of the two PDFs by Eric (rehearsal testing → staging) is what will reveal them.

### 237f — meta values that are arrays, and the allow-list (2026-12-26)

Found by the first real export of Eric (section 58840, 29 posts): `Array to string conversion` in `WordPressTransferSite::read()` — `_books_project` and `_books_profile` are **arrays** (author, folios, scaling...; no id inside), cast to the string "Array". Now a meta value is **kept as it is** (exporter and importer touch only strings for the placeholders; `wp_slash()` goes through arrays; the "same as the file" test compares arrays with their keys sorted at every level), covered by `test_array_meta_travels_as_it_is`. The allow-list gets `wp_media_helper_date` and `byline` (from the `meta_left` of that export, on the advice of the infrastructure session; filter `books_transfer_meta` to change it). Left out on purpose: `_access_token*` (a secret that must differ), `_wp_old_date`, and the derived `_books_page_map`, `_index_signals`, `_index_images`, `_index_harvest` (rebuilt by `books pdf --numbered`/`--force` and by the reading of the pages). **The files exported before this commit must be exported again.** Note on `books pdf`: the cache key depends on the modification date of the post, the format and the settings, not on the units, associations, index or theme, so a cached PDF can be out of date: use `--force` when comparing.

### 237g — what the first real import showed (2026-12-26)

First real import (staging, copy of production, commit 8c68596) by the infrastructure session: two differences from testing. (1) **The date of a draft section was replaced** by the date of the import: `wp_update_post` gives a draft the current date unless `edit_date` is true; the write now sets it. (2) **15 `post/category` motifs got another evidence (`kind: any`, `levels`) and two topics gained a key**: the posts written by the import fired `wp_after_insert_post` / `set_object_terms`, so the Index module read them again at shutdown and rewrote what had just been imported. Fix: Books fires `books_transfer_writing` / `books_transfer_written` around each post write; the Index module (`Reading`, a counter) then skips `queue_post` and the single-page reading (`PagesService::on_save`). A reading started later (the periodic job, a manual `index pages`) still reads the page as usual. A motif that exists gets the evidence of the file (`Designations::set_evidence`). **Not undone**: a key that a reading added to a topic stays (an import adds keys, never removes them), so staging should be taken again from production before the next try. The PDF difference (35 vs 36 pages, doubled title, margins) is not explained by these two points and is being compared by the other session. Automated tests only.

### 237h — speed of the media lookups (2026-12-26)

The first real import (1337 media) took more than 5 minutes, nearly all of it in the database: one search on `postmeta.meta_value` (`_wp_attached_file`, not indexed) per media, and the posts found by guid again for every relation. Now `WordPressTransferSite` loads **every attachment by file in one query** (newest first, as `get_posts()` gave it) and **every attachment by guid in one query** into a `LookupCache` and searches in memory; the posts found by guid are remembered (only the ones found: a post can be created later). The tables are dropped when the site changes (`write`, `register_attachment`, `discard`). Same results as before, so the behaviour is unchanged; `LookupCache` is covered by tests, the WordPress queries were **never run on a real site**: Eric's import will say how long it takes now.

### 237i — the variants of templates travel with the section (2026-12-26)

Found by the first real rehearsal (staging): the PDF was right (36 pages) only **after** the declarations `modes/has-variant` (`section` → `section-print`, `section-avec-couverture` → `section-avec-couverture-print`, qualified by the mode `print`) and `modes/has-part-variant` (`section-item` → `section-item-print`) had been added by hand: without them the section is laid out by the wrong templates. Now the document has a block `modes`, written by `Modes\Transfer\VariantsTransfer` through the same filters as the index (`books_transfer_blocks`, `books_transfer_import_block`, `books_transfer_restore_block`; Books names no Modes class): **all the declarations of the active theme**, by slug of template and of mode (no id). Rules, as for the rest: `check` and `--dry-run` list them; a file made for **another theme**, or a **mode that does not exist here**, is a conflict that stops the import (nothing written, non-zero exit); a template that has **another variant in the same mode** has it **replaced** (the file wins), a declaration of the theme that the file does not have is **removed**, both **journalled** and put back by `restore-relations` (a replaced one only if nothing else is declared for that source and mode now); `--keep-extra` keeps what is there and reports a replacement that cannot be made; run twice, nothing changes. **Export warns** (`To check:` in the output, `block_notes` in the report) about a template or part stored in the **database** (`wp_template`, `wp_template_part`) that a variant uses or that is the page template of an exported post: it hides the file of the theme and is **not transported**. (Corrected on 2026-12-26 after the rehearsal: only a template whose `wp_theme` term is the **active theme** counts; the ones of an old theme hide nothing. That query is WordPress's and was never run on a real site; the stand-ins cannot test it.) Not covered: the option `books_list_items` and `index_sources` (the rollout script copies or compares them), and the templates themselves (the theme repository). Automated tests only (a real database for the statements, the lookups of WordPress as stand-ins); never tried on a real site.

### 237e — the PDF of a section from the command line

Requested by Eric on 2026-12-26, to fetch the PDF of a section on a server and compare testing and production. `wp otherguise books pdf <post> [--mode=print] [--file=<path>] [--project=<id>] [--numbered] [--force] [--dry-run]` (class `Cli\PdfCommand`): `<post>` is an id or a slug; `PdfJobs::render_now()` runs the conversion **in the process of the command** (the job that `request()` would queue for WP-Cron is run at once; the real scheduler is put back afterwards), so it needs the rendering server of `books_renderer` and the post must be published, **or** have a private link of the Access module: the command line has no user, so for a section that is not published it must be run with the WP-CLI option `--user=<login>` (a user who may share private links), else it is refused with a hint. The same cache key and file as the button of the administration: a PDF already in the cache is reused unless `--force`; `--file` copies it (an existing file is replaced; the directory must exist). `--dry-run` converts nothing and says whether the cache holds this PDF (non-zero exit when it does not). Exit code non-zero on any refusal (unknown post or mode, no server, failed conversion, file not written). Tried only under PHPUnit with a fake renderer; **never with a real Gotenberg server or on a real WordPress**. The cache file name is a hash: this command is the way to get the file without knowing it.

## Exit codes and automation

Every command returns a **non-zero exit code on a refusal** and is usable without intervention by the rollout script (`--dry-run`, then the real run, a report). Each can be run twice.

## Honest limits

Everything is tried only under PHPUnit with stand-ins of WordPress and a MariaDB for the statements. **Never tried on a real WordPress**: media registration, the real uploads directory, the index of the real section. The rehearsal between testing and staging is Eric's.
