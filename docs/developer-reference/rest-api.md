---
title: REST API
parent: Developer Reference
nav_order: 5
---

# REST API
{: .no_toc }

When TermConnect is active, it adds fields to standard WordPress term endpoints for TermConnect-enabled taxonomies.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## `X-TermConnect` request header

TermConnect sends `X-TermConnect: {version}` on outbound requests to peer sites (delegated identity fetches, peer post requests). On a peer running TermConnect, this header adds `tconn_links` to term responses, and it's required by the `tconn/v1/group-members` endpoint.

## `X-HyperTaxonomy` request header

A separate, HyperTaxonomy-owned gate (see HyperTaxonomy's [Peer collection requests](https://hypertaxonomy.org/hypertaxonomy/developer-reference/rest-api.html#peer-collection-requests-x-hypertaxonomy-request-header)): on *collection* term responses, HyperTaxonomy only includes `htax_redirect`, `htax_includes` and `htax_relationships` when the request carries an `X-HyperTaxonomy: {version}` header and asks for them in `_fields` — `_fields` alone is not enough, and there is no error or empty-but-present field to signal the omission, the keys are simply absent. `X-TermConnect` does **not** satisfy this gate; the two headers are independent. Any TermConnect code fetching a peer's full taxonomy collection with [relationship delegation](../user-guide/shared-vocabularies.html#relationship-delegation) enabled must send both headers. `tconn_sv_fetch_taxonomy()` (Shared Vocabularies full-taxonomy sync) sends `X-HyperTaxonomy` whenever it requests those fields.

## Term endpoints

Individual (`/wp/v2/{taxonomy}/{id}`) and collection (`?slug=…`) term responses carry:

- `htax_redirect` — stub of the redirect target (`{ id, name, slug, taxonomy, link }`) when the term is a HyperTaxonomy redirect. The field itself is registered by HyperTaxonomy. On collection endpoints, it's only present when the request carries `X-HyperTaxonomy`, as TermConnect's delegated identity fetches do.
- `tconn_links` — TermConnect external links: a flat array of `{ url, platform, label, type_label, fetched_at }` objects. `label` is the linked item's name, such as the remote term's name; `type_label` is the name of its link type, such as the peer site's or *Wikidata*, shown with it in See also links. Built by `tconn_build_merged_links()` which combines local `_tconn_link_*` identifiers and delegated links from `_tconn_delegated_links_data`, applying override logic (when a delegated link and a local link share the same site, the delegated link wins). Present on both individual and collection endpoints of TermConnect-enabled taxonomies when the request carries `X-TermConnect` (see below). Gated by the **Share external links** setting. Peer sites use this field for [FOAF discovery](peer-fetch-api.html#foaf-discovery) and identity sync — a peer site only needs TermConnect active, not HyperTaxonomy.

## Post endpoints

With HyperTaxonomy active, its [scored post collections](https://hypertaxonomy.org/hypertaxonomy/developer-reference/rest-api.html#scored-post-collection-get-wpv2posts) (`/wp/v2/posts` with `orderby=score`, which peers running TermConnect request) carry one more field:

- `tconn_term_peers` — the WordPress peers each term on the post is linked to, keyed by term ID. Each value has a `peers` array of `{ origin, slug }` objects and, when the term has external links, a `tconn_links` array in the same shape as the term field above. Terms hidden in HyperTaxonomy are left out for everyone. It is `null` on other post responses. A site fetching peer posts caches it to discover its peers' peers without an extra term request; see [FOAF Discovery](peer-fetch-api.html#foaf-discovery).

## Term lookup by identifier: `tconn/v1/terms-by-uri`

```
GET /wp-json/tconn/v1/terms-by-uri?uri[]=https://www.wikidata.org/wiki/Q28865&uri[]=urn:atcf:place:US:62704:123%20main%20street
```

Returns the terms that have any of the given URIs in their `_tconn_uris` index, a multi-value meta key (one row per URI) rebuilt from all local and delegated links, plus URIs other plugins add (`tconn_index_extra_uris`), whenever a term's links change. Each entry is `{ uri, taxonomy, rest_base, id, slug }`, one per matched URI and term. Up to 50 URIs per request.

- **Every taxonomy** shown in the REST API is searched, not only TermConnect-enabled ones: an identifier names the thing itself, whichever taxonomy a site files it under. Taxonomies that aren't publicly viewable are left out unless the caller can manage their terms.
- Terms HyperTaxonomy hides from the caller are left out. A match on a term whose HyperTaxonomy redirect is in effect returns the redirect's target, provided both are visible to the caller.
- Requires the `X-TermConnect` request header (403 without it).

`[tconn_peer_posts]` uses it to find peer terms when no explicit peer slug is configured: one request per peer for all identifiers of the post's terms.

The `tconn_links` field is only included in term responses when the request carries an `X-TermConnect` header — other consumers get `null` for it, or don't see it at all if `_fields` leaves it out. TermConnect's **Share external links** setting (`expose_links_api`) is a second gate: disabling it suppresses `tconn_links` even for requests from TermConnect sites, letting you run TermConnect for internal term delegation only.

HyperTaxonomy also adds [`htax_locations`](https://hypertaxonomy.org/hypertaxonomy/developer-reference/locations-proximity.html#location-data-in-rest-responses-htax_locations) to term REST responses while As the Crow Flies is active with its **Share location data** setting on. Cross-site term matching by location flows through the generic URI index (`tconn_index_extra_uris` → `_tconn_uris`) and the [`terms-by-uri`](#term-lookup-by-identifier-tconnv1terms-by-uri) lookup, so location-bearing terms are matched the same way as any other shared identifier; HyperTaxonomy counts an address match at half weight through `tconn_identifier_match_weight`.

## Other registered surfaces

- `tconn_content` and `show_ui` (boolean fields on the `/wp/v2/taxonomies` endpoint) — `tconn_content` mirrors the taxonomy's `public` flag, and `show_ui` its `show_ui` flag. The Shared Vocabularies form uses them to leave utility taxonomies out of its list.
- `GET /wp-json/tconn/v1/group-members?group_slug={slug}` — returns the member terms of a HyperTaxonomy term group on the queried site, across TermConnect-enabled taxonomies (`taxonomy`, `id`, `slug`, `name`, `description`, `parent`, `parent_slug`, plus `tconn_links` when **Share external links** is on). Gated by the `X-TermConnect` header; used for cross-site shared-vocabulary resolution. A hidden group returns 403, and hidden member terms are omitted, unless HyperTaxonomy lets the caller see hidden terms (peer sites call it anonymously, so for them hidden groups and members are always withheld). Members of taxonomies that aren't publicly viewable are left out unless the caller can manage that taxonomy's terms. A member's parent is reported only when it is visible to the caller (otherwise `parent` is `0` and `parent_slug` is empty).

The block editor's peer-picker checklist does **not** use REST: the configured peers (`tconn_get_browsable_peers()`) are localized into `window.TConnPeers` on each block's editor script at registration time, avoiding a runtime round-trip.

## Gotcha: `register_rest_field()` on `post_tag`

WP core's `WP_REST_Terms_Controller::get_item_schema()` hardcodes the schema `title` for the `post_tag` taxonomy to `'tag'` instead of the taxonomy slug (a REST-API-era naming holdover; `category`'s title equals its own slug, unaffected). `register_rest_field()`'s field lookup keys off that schema title, not the slug passed to `register_taxonomy()` — so `register_rest_field( 'post_tag', ... )` registers without error but the field **silently never appears** in any real `post_tag` REST response, even when explicitly requested via `_fields`. `tconn_links` is registered through `tconn_rest_field_object_type( $taxonomy )` (above `tconn_register_links_field()`) specifically to route around this — any future `register_rest_field()` call on a taxonomy must go through it (or replicate the `post_tag` → `tag` mapping) to work correctly. HyperTaxonomy itself avoids the whole class of bug by using `rest_prepare_{taxonomy}` filters, which are keyed by the real taxonomy slug — prefer that pattern for new taxonomy-REST-enrichment code.
