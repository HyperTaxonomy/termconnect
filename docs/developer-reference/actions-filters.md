---
title: Actions & Filters
parent: Developer Reference
nav_order: 4
---

# Actions & Filters
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Actions

### External links changed

`tconn_term_uris_changed`

Fired by `tconn_rebuild_uri_index()` after it rebuilds a term's URI index: whenever an external link is saved or deleted, a delegation starts or ends, or delegated links are refreshed. The index is already current when it fires. Use it to invalidate caches that depend on a term's external URI set.

```php
add_action( 'tconn_term_uris_changed', function( int $term_id ) {
    // Rebuild anything derived from the term's identifiers.
} );
```

HyperTaxonomy hooks this action and fires it again as [`htax_term_uris_changed`](https://hypertaxonomy.org/hypertaxonomy/developer-reference/actions-filters.html#external-uris-or-locations-changed). Plugins that integrate through HyperTaxonomy should hook the HyperTaxonomy action instead.

## Filters

### Register link types

`tconn_link_types`

Register additional link types programmatically. Receives and returns an associative array keyed by slug.

```php
add_filter( 'tconn_link_types', function( array $types ): array {
    $types['my-db'] = array(
        'slug'             => 'my-db',
        'label'            => 'My Database',
        'uri_prefix'       => 'https://mydb.example.com/entry/',
        'platform'         => 'other',
        'enabled'          => true,
        'show_on_archives' => true,
        'taxonomies'       => array(),
    );
    return $types;
} );
```

A registered type may include a **`provider`** key (your plugin slug). Types with a non-empty `provider` are **hidden from the Peer Sites admin screen** (managed by your own plugin instead) and are never written to the `tconn_link_types` option — but they remain fully active for term editing, REST, and peer matching.

### Link URL

`tconn_link_uri`

Filter the final URL built for a link-type + identifier pair (`tconn_get_link_uri()`). Lets a plugin produce per-network, per-taxonomy, or transformed URLs the default `uri_prefix . id` concatenation can't express.

```php
add_filter( 'tconn_link_uri', function( ?string $url, string $slug, string $id, array $type, string $taxonomy ): ?string {
    if ( 0 === strpos( $slug, 'social_' ) ) {
        // e.g. hashtag URL on the 'hashtag' taxonomy, profile URL on 'mention'.
    }
    return $url;
}, 10, 5 );
```

### Identifier autocomplete

`tconn_suggest_config` / `tconn_parse_suggest_response`

Add live autocomplete to the term-edit identifier field for a link type you registered. `tconn_suggest_config` is consulted (after TermConnect's own built-in identifier types and the `mediawiki` platform fallback) for a type with no built-in config; return `[ 'url' => <template>, 'parser' => <id> ]` to enable suggestions. `{query}` in the URL template is replaced with the URL-encoded search term and the request is made **server-side to that fixed endpoint only** — the term is the sole interpolated value, so arbitrary-URL SSRF is not possible. Pair with `tconn_parse_suggest_response` to turn the response body into `{ value, label }` suggestions for your `parser` id.

Two optional refinements:

- `'free_text' => true` makes suggestions **advisory** rather than required — typed input that matches no suggestion is still accepted (appropriate for handles the editor may already know).
- The `$taxonomy` argument (the term being edited) lets you offer suggestions only where they make sense — e.g. a profile search only on a `mention` taxonomy.

```php
add_filter( 'tconn_suggest_config', function( $config, string $slug, $type, string $taxonomy ) {
    if ( null !== $config || 'social_github' !== $slug || 'mention' !== $taxonomy ) {
        return $config;
    }
    return array(
        'url'       => 'https://api.github.com/search/users?q={query}&per_page=8',
        'parser'    => 'my_github',
        'free_text' => true,
    );
}, 10, 4 );

add_filter( 'tconn_parse_suggest_response', function( array $results, string $body, string $parser ): array {
    if ( 'my_github' !== $parser ) {
        return $results;
    }
    $data = json_decode( $body, true );
    $out  = array();
    foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
        if ( ! empty( $item['login'] ) ) {
            $out[] = array( 'value' => $item['login'], 'label' => '@' . $item['login'] );
        }
    }
    return $out;
}, 10, 3 );
```

### Enabled taxonomies

`tconn_enabled_taxonomies`

Filter the list of TermConnect-enabled taxonomies (`TConn_Settings::get_enabled_taxonomies()`). Lets a companion plugin opt its taxonomies into TermConnect behavior — the `tconn_links` REST field, peer term resolution by shared identifier, and "See also" — without writing them into the `tconn_enabled_taxonomies` option. The result is normalized to a unique list of taxonomy slug strings.

This is what makes cross-site matching by shared identifier work for a companion's terms. For example, the TermConnect Social plugin adds its `mention` taxonomy so that two peer sites storing the same network handle for a person are matched by the resulting profile URI — even when the term slugs and labels differ — through the same identifier-overlap path TermConnect already uses for shared locations.

```php
add_filter( 'tconn_enabled_taxonomies', function( array $taxonomies ): array {
    $taxonomies[] = 'mention';
    return $taxonomies;
} );
```

### People taxonomies

`tconn_taxonomy_peer_authors`

Declare that a taxonomy's WordPress-peer links map to **authors** (WP users) rather than to peer terms. A "people" taxonomy (e.g. TermConnect Social' `mention`) represents a person, who on a peer site is an author. When `true`, the term-edit identifier field autocompletes the peer's authors (via the SSRF-safe users proxy; the special non-configurable "Local site" peer lists local authors instead) and the link resolves to the peer's `/author/{nicename}/` archive.

```php
add_filter( 'tconn_taxonomy_peer_authors', function( bool $is_author, string $taxonomy ): bool {
    return 'mention' === $taxonomy ? true : $is_author;
}, 10, 2 );
```

### Normalize identifiers before saving

`tconn_link_value`

Normalize or validate a link identifier before it is stored ([`tconn_set_term_link()`](term-links-api.html#per-term)). Useful for cleaning up free-form input — stripping an `@`, reducing a pasted profile URL to a handle, etc. Return an empty string to reject the value (the link is removed rather than stored).

```php
add_filter( 'tconn_link_value', function( string $id, string $slug, array $type ): string {
    if ( 0 !== strpos( $slug, 'social_' ) ) {
        return $id;
    }
    $id = ltrim( trim( $id ), '@' );
    return preg_match( '/\s/', $id ) ? '' : $id; // a handle has no spaces
}, 10, 3 );
```

### "See also" HTML

`tconn_term_links_see_also_html`

Override the full "See also" HTML before it is appended to the archive description. Return an empty string to suppress.

```php
add_filter( 'tconn_term_links_see_also_html', function(
    string  $html,
    WP_Term $term,
    array   $items   // [ ['url' => ..., 'label' => ...], ... ]
): string {
    return $html;
}, 10, 3 );
```

### Extra URIs for cross-site matching

`tconn_index_extra_uris`

Contribute extra URIs to a term's `_tconn_uris` index — the index TermConnect matches against for cross-site term resolution (`tconn/v1/terms-by-uri`) — without owning a TermConnect link type. Fired inside `tconn_rebuild_uri_index()` after the local and delegated link URIs are collected.

This is how a term's identity can come from a source other than a link type. For example, HyperTaxonomy injects a [normalized-address URI](https://hypertaxonomy.org/hypertaxonomy/developer-reference/locations-proximity.html#normalized-address-uris-for-cross-site-term-matching) derived from As the Crow Flies, so peer and FOAF terms describing the **same place** match by shared location even when their slugs and labels differ. (Trigger a rebuild via `tconn_rebuild_uri_index( $term_id )` when your source data changes, so the index stays current.)

```php
add_filter( 'tconn_index_extra_uris', function( array $uris, int $term_id ): array {
    $uris[] = 'urn:example:place:US:62704:123-main-street';
    return $uris;
}, 10, 2 );
```

### Weight of an identifier match

`tconn_identifier_match_weight`

How much a peer term matched by a shared identifier URI counts in `[tconn_peer_posts]` ranking, relative to a term matched by slug (1.0). Arguments: the weight (default 1.0), the shared URI, the local term ID, and the matched peer term (`uri`, `taxonomy`, `id`, `slug`). A URI that identifies the same thing, such as a Wikidata item, should keep 1.0. A URI that only says two terms share something weaker can count less: HyperTaxonomy returns 0.5 for normalized-address URIs, because terms at the same address aren't necessarily the same thing.

```php
add_filter( 'tconn_identifier_match_weight', function( float $weight, string $uri ): float {
    return str_starts_with( $uri, 'urn:example:region:' ) ? 0.3 : $weight;
}, 10, 2 );
```

### Term URIs for other plugins

`htax_term_uris` *(HyperTaxonomy-defined)*

TermConnect populates this HyperTaxonomy filter with URIs from all enabled link types that have a value set on the term. Hook into it to add your own URIs alongside TermConnect's. HyperTaxonomy documents the filter in [Cross-Plugin Data](https://hypertaxonomy.org/hypertaxonomy/developer-reference/cross-plugin-data.html#term-uris).

```php
add_filter( 'htax_term_uris', function( array $uris, int $term_id ): array {
    $uris[] = 'https://mydb.example.com/entry/42';
    return $uris;
}, 10, 2 );
```

### Peer posts for other plugins

`htax_term_external_posts` *(HyperTaxonomy-defined)*

TermConnect populates this HyperTaxonomy filter with related posts fetched from the term's configured WordPress peer sites, as plain normalized post arrays. Consumers read them (visibility-gated) via `htax_get_term_external_posts()` — see [External Documents API](external-documents.html). Hook into it to contribute documents from your own source.

```php
add_filter( 'htax_term_external_posts', function( array $docs, int $term_id, array $args ): array {
    // $docs[] = [ 'url' => …, 'title' => …, 'date_gmt' => …, 'excerpt' => …, … ];
    return $docs;
}, 10, 3 );
```

### Terms menu position

`tconn_admin_menu_position`

Filters the position of the **Terms** admin menu when TermConnect adds it (HyperTaxonomy inactive): `6` (directly below Posts) when the Advanced setting **Terms menu position** is on, otherwise `null`, which puts it after the core WordPress menus. With HyperTaxonomy active, use its `htax_admin_menu_position` filter.

### Peer-site registry

`htax_peer_sites` *(HyperTaxonomy-defined)*

TermConnect adds its WordPress peers and feeds to HyperTaxonomy's read-only peer-site registry, keyed by link type slug. Each entry has `slug`, `label`, `platform` (`wordpress` or `feed`) and `origin`. HyperTaxonomy stores nothing; TermConnect remains where peers are configured. See HyperTaxonomy's [Cross-Plugin Data](https://hypertaxonomy.org/hypertaxonomy/developer-reference/cross-plugin-data.html#peer-sites).

### Links and delegations when terms merge or convert

`htax_merge_terms_check`, `htax_before_merge_terms`, `htax_after_merge_terms`, `htax_convert_terms_check`, `htax_before_convert_terms`, `htax_before_convert_term`, `htax_after_convert_term`, `htax_after_convert_terms` and the result messages filters *(HyperTaxonomy-defined; see [how plugins take part in merges and conversions](https://hypertaxonomy.org/hypertaxonomy/developer-reference/actions-filters.html#how-plugins-take-part-in-merges-and-conversions))*

A term's external links and its delegated identity are term meta, which WordPress deletes with the term. TermConnect keeps them before HyperTaxonomy deletes a term (`htax_before_merge_terms` for a merge's sources, `htax_before_convert_term` for a converted term) and puts them back afterwards, on every merge and conversion: from the Merge Terms and Convert Terms pages, from code, and conversions by other tools.

On those pages, TermConnect's section of the check step offers the choices: for the external links, HyperTaxonomy's shared choice (leave them on the redirect stubs, move or copy them to the remaining or new term, or delete them); for each delegated term, keep the delegation on its stub, move it to the merge target, or let it end, and for a conversion, whether to delegate the new term. Operations started elsewhere use the defaults (links stay on the stubs, or move without stubs), or HyperTaxonomy's operation-wide preference when the caller passes one; TermConnect's own merge proposals pass `move`. The choices and what follows from them are described for site owners in [Delegated Identity&nbsp;→ Merging and converting terms](../user-guide/delegated-identity.html#merging-and-converting-terms).

### Syncing remote relationship types

`htax_sync_remote_relationship_types` *(HyperTaxonomy-defined)*

Fired from **Terms&nbsp;→ Term Relationship Types** when a relationship type imported from a peer is synced (see HyperTaxonomy's [filter reference](https://hypertaxonomy.org/hypertaxonomy/developer-reference/actions-filters.html#sync-a-remote-relationship-type)). TermConnect fetches the peer's relationship types and returns `{ success, message, created, synced }`.
