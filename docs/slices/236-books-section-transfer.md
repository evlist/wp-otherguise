<!-- SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com> -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later -->

# Slice 236 — Books: move a section from one site to another

Status: **coded, never tried on a real WordPress** (236a, 236b, 236c). Dependencies: 223 (sections), 230 (projects). Requested on 2026-12-20 by the infrastructure session at Eric's request; Eric said **go** with the choices below.

## Why

Eric designed a complex, unpublished section on the **testing** site (posts as units, Triples relations, settings of the section). The new code is rolled out to **production** in one go; the section has to be moved there afterwards **without redoing it**. Some of its posts exist on production too (same post, content modified on testing). The site options of Otherguise are identical on both sites: the need is the **content**.

## The commands

```
wp otherguise books section export <post id|slug> --to=<file> [--with-projects]
wp otherguise books section check  <file>                      (read-only: what would change)
wp otherguise books section import <file> [--status=<s>] [--dry-run]
wp otherguise books section unimport <file|uid> [--dry-run]    (undo an import)
```

`remove` already exists (it takes a post out of a section), so the undo is `unimport`. Every command **can be run twice** (the model is `wp otherguise media migrate`): `--dry-run`, a report, a way to check.

## What a section is, and what is moved

- The section is an ordinary post or page. It is a section because of a Triples statement `books/is-section`; its units are `books/contains` statements, ordered by date unless a statement carries a `triples/position` qualifier (a statement about the statement). Sub-sections are units that are sections.
- **Moved**: the section and every unit below it (title, content, excerpt, slug, status, dates, parent, menu order), an **allow-list of meta** (`books_merge_limit`, `_wp_page_template`; filter `books_transfer_meta`), the featured image, **terms by taxonomy and slug**, and the **Triples relations** whose subject is one of these posts and whose predicate starts with `books/` or `triples/` (filter `books_transfer_predicates`), with their qualifiers.
- **Not moved**: the site options, the Access private-link token (a secret), and the `index/*` relations (derived: run `wp otherguise index pages run --post=<id>` after the import). The export **lists the meta keys it left out**.
- **Media are references only**: every attachment used (featured image, a block that carries an attachment id, a relation) is listed with its guid and its file; the import **reports** the ones that do not exist on the target and copies nothing.
- **Projects** (`books_project`, `books_printer`): by default the file records the project whose root is the section and its profile as **references** (guid and title) and the import reports whether they exist; **nothing is created**. `--with-projects` exports and imports them too (guid match, `books/root` and `books/profile` remapped).

## The file (JSON, `format` 1)

`format`, `version`, `uid`, `exported_at`, `synced_at` (the `otherguise_site_synced_at` of the source), a `site` label, `root`, `posts`, `relations`, `attachments`, `terms`, `references`. **No id of the source in a relation, no option, no secret, no absolute address of a site**: the home address and the uploads address are replaced by `{{site}}` and `{{uploads}}` (and their JSON-escaped forms) in the content, the excerpt and the meta. The one exception is the post `guid`, kept as an **opaque identifier** (it is a string used to recognise the post, not a link). Attachments and posts carry a `source_id` that is used only to **remap the ids inside blocks**.

## Identity and remapping

- A post is recognised by its **`guid`**: on the target, first by the meta `_otherguise_source_guid` (set by a former import), then by its own guid (posts copied from production keep it). A new post is given the source guid.
- Every id is **remapped by guid**: parent, units, relations, the featured image, terms (taxonomy and slug, created when missing and reported), and the ids inside the blocks of the content (`core/image`, `core/cover`, `core/video`, `core/audio`, `core/file` `id`, `core/media-text` `mediaId`, `core/gallery` `ids`, and the `wp-image-N` classes). The four Books blocks carry **no post id**. A block that carries an id that is not an attachment of the file is **reported, not touched**.
- The import records `_otherguise_source_guid` and, on the posts it **creates**, `_otherguise_import_uid` (what `unimport` removes).

## An existing post on the target

The exported content is applied; **the old content is kept as a WordPress revision** first; a post whose exported fields equal the target's is left alone (no write, no revision). A target post **modified after the `synced_at` of the file** is **reported as a divergence, never blocked**. The status of a post stays as it is on the target; `--status` sets the status of the posts the import **creates**; nothing the import creates is published unless the file says so and `--status` allows it.

## Slices

- **236a**: the file format, the exporter, `section export`.
- **236b** (coded, automated tests only): `section check` and `section import` (ids, relations, revisions, `--dry-run`, `--status`). `check` and `import --dry-run` are the same walk without any write. The import uid is the uid of the file, so `unimport` (236c) finds what a file created. A post that exists keeps its status; one modified after the file's `synced_at` is reported, not blocked. Relation failures (a predicate or an end the target refuses) are reported and do not stop the import. A dry run counts the terms it would create and does not check relations whose end is a term that will be created. Found while testing: core blocks are written `wp:image`, not `wp:core/image`; the id remapping now accepts both.
- **236c** (coded, automated tests only): `section unimport <file|uid> [--dry-run]` sends to the trash the posts that carry the import uid (the uid of the file; a post the import only updated is not touched, its former content is a revision; the relations are left so that a restore from the trash is whole; the command can be run twice). `export --with-projects` adds the projects whose root is the section and their printer profiles to the posts of the file (their `books/root` and `books/profile` relations travel and are remapped by guid; `_books_project` and `_books_profile` join the meta allow-list); without it the import reports the projects of the section that the target does not have (`missing_projects`).

## Honest limits

Everything runs under automated tests (PHPUnit with stand-ins of WordPress and a MariaDB for the statements). **Never tried on a real WordPress**: the revisions, `wp_insert_post` with a given guid, the terms, the real `wp section` data of Eric. Eric rehearses on staging before production.
