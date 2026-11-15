---
title: Peer Fetch API
parent: Developer Reference
nav_order: 2
---

# Peer Fetch API
{: .no_toc }

Public functions for fetching and scoring posts from peer sites and feeds. All caching uses WordPress transients.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

### Validation

```php
tconn_external_validate_origin( string $origin ): bool
// Returns true when the origin is a safe, publicly reachable HTTP(S) host.
// Blocks private IPs and loopback addresses. Call before any outbound request.

tconn_external_is_blacklisted( string $origin ): bool
// Returns true when the origin's host is a blocked domain or one of its subdomains.

tconn_external_is_ht_enabled( string $origin ): bool
// Returns true when the peer runs HyperTaxonomy (checks X-HyperTaxonomy header).
// Cached per origin; failures cached 5 minutes.

tconn_external_is_tconn_enabled( string $origin ): bool
// Returns true when the peer runs TermConnect (checks X-TermConnect header).
// Same caching. Check this before calling peer-only routes such as tconn/v1/terms-by-uri.
```

### Term Resolution

```php
tconn_external_resolve_term_id( string $origin, string $taxonomy, string $slug ): ?int
// Resolves a remote term slug to its numeric ID. Cached 24 hours.

tconn_external_search_terms( string $origin, string $taxonomy, string $search, int $per_page = 5 ): array
// Searches for terms on a peer site by keyword. Returns [{id, name, slug}, ...]. Cached 5 minutes.

tconn_external_get_term_data( string $origin, string $taxonomy, int $term_id ): array
// Fetches tconn_links and htax_includes for a remote term (for FOAF discovery).

tconn_external_get_term_data_batch( string $origin, string $taxonomy, array $term_ids ): array
// Same data for many terms at once, keyed by term ID: one collection request per
// up to 100 uncached terms, sending both X-TermConnect and X-HyperTaxonomy so collection
// responses include htax_includes. Shares tconn_external_get_term_data()'s per-term cache.
```

### Author Search (peer users)

```php
tconn_external_search_users( string $origin, string $search, int $per_page = 8 ): array
// Searches a peer site's authors via its public /wp/v2/users endpoint.
// Returns [{id, name, slug, url}, ...]. Cached 5 minutes. Authors-only and
// best-effort: WP core exposes only users with published posts to unauthenticated
// REST, and a peer may disable the endpoint.
```

This powers the term-edit author autocomplete for "people" taxonomies (see the [`tconn_taxonomy_peer_authors`](actions-filters.html) filter): on such a taxonomy a WordPress-peer link searches the peer's authors instead of its terms, and the built-in non-configurable **"Local site"** peer (which points at this site's own origin) lists **local** authors via `get_users()`: users who can write posts, matched on their display names and nicenames, never their login names. The peer is always identified by a configured link-type slug, never a raw URL, so it is SSRF-safe.

### Post Fetching

```php
tconn_external_fetch_posts( string $origin, string $taxonomy, array $all_term_ids,
    bool $show_thumbnail, int $fetch_size, int $ttl, string $peer_site_slug = '',
    array $window = array(), ?string $search_keyword = null ): array
// Standard WordPress fetch (no HyperTaxonomy scoring). Works on any WordPress site.
// Pass $peer_site_slug to scope the cache to a specific link type.
// $window: optional date window, [ 'modified_after' => ISO 8601, 'modified_before' => ISO 8601 ],
// sent as the core REST modified_after and modified_before parameters, so the peer returns
// only posts last modified inside it. Either key may be empty or missing for no limit.
// Same on both functions.
// $search_keyword: null (default) fetches newest first; a keyword sends
// ?search={keyword}&orderby=relevance instead. An empty keyword returns [].

tconn_external_fetch_scored_posts( string $origin, string $taxonomy, array $term_id_map,
    string $match_mode, array $term_weights, bool $show_thumbnail, int $fetch_size, int $ttl,
    string $peer_site_slug = '', bool $expand = false, array $window = array() ): array
// HyperTaxonomy-scored fetch. Automatically caches tconn_term_peers for FOAF discovery.
// $term_id_map:   [ primary_id => [include_id, ...], ... ]
// $term_weights:  [ term_id => weight, ... ] (per-term; sent as htax_term_weights, default 1.0)
// $expand:        true sends htax_expand=1 so the peer matches via its own relationship graph
```

### How [tconn_peer_posts] Queries Peers

- **Identifier matching.** With no remote slug configured, the term's external identifiers are looked up on peers running TermConnect, one [`tconn/v1/terms-by-uri`](rest-api.html#term-lookup-by-identifier-tconnv1terms-by-uri) request per peer, across all of the peer's taxonomies. A match is queried under the taxonomy it was found in, whatever the link type's remote taxonomy, which only applies to slugs. Its weight is multiplied by `tconn_identifier_match_weight` (1.0 by default). Peers without TermConnect are skipped.
- **HyperTaxonomy peers** get a [scored request](https://hypertaxonomy.org/hypertaxonomy/developer-reference/rest-api.html#scored-post-collection-get-wpv2posts) with `htax_includes`, `htax_match` and `htax_term_weights`, a per-term weight map derived from local per-taxonomy relevance settings (direct weight for primary and synonym terms, container weight for included terms). `peer_expand="true"` adds `htax_expand=1`. The peer returns `htax_score` from its own search index.
- **Standard WordPress peers** get a standard `?tags=` request, and scoring happens locally with the same per-term weights.
- **Source-post weighting.** When HyperTaxonomy is active, each term's weight also reflects its strength score for the current post, folded into `htax_term_weights` for HyperTaxonomy peers.
- **Multiple taxonomies.** A peer is queried once per taxonomy, because the taxonomy filter can't express OR across taxonomies. A post returned for several taxonomies is scored as `combined = Σ(sᵢ × Wᵢ) / Σ Wᵢ`, where `sᵢ` is the per-taxonomy normalized score and `Wᵢ` is the total query-term weight for taxonomy *i*. The result stays between 0 and 1.

### Scoring & Cache

```php
tconn_external_score_posts( array $posts, array $term_id_map, array $id_to_slug, array $term_weights ): array
// Client-side per-term weighted scoring for non-HyperTaxonomy peers ($term_weights: [ term_id => weight ]).
// Same formula as HyperTaxonomy server-side scoring.

tconn_external_clear_site_cache( string $peer_site_slug ): void
// Invalidates all cached post lists for a link type. Called by the admin Clear Cache button.
// tconn_external_clear_site_cache( 'my-wp-blog' );
```

### FOAF Discovery

```php
tconn_external_cache_term_peers( string $remote_origin, array $raw_posts ): void
// Extracts tconn_term_peers from post responses and writes to local FOAF cache.
// Called automatically by tconn_external_fetch_scored_posts.

tconn_external_get_foaf_candidates( string $origin, array $term_taxonomy_map, array $visited ): array
// Returns peer candidates via two mechanisms:
// A (targeted): fetches tconn_links from remote term endpoints
// B (opportunistic): reads the local FOAF cache from prior responses
// Returns [{origin: string, slug: string}, ...]. Filters blocked and already-visited origins.
```
