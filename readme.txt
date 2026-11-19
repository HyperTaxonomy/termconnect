=== TermConnect – External Links for Taxonomy Terms ===
Tags: taxonomy, peer sites, external links, external service, Wikidata, RSS, feeds, related posts
Contributors: eugenevv
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Enrich your posts with related content on any topic from a decentralized network of sites and feeds sharing your vocabulary — curated, not crawled.

== Description ==

TermConnect connects WordPress taxonomy terms to the global web of knowledge. Attach external identifiers, delegate term definitions to authoritative sources, mirror shared vocabularies from peer sites, and pull related content from a network of peers. No central coordination required — each site connects directly to the others it trusts.

Works with any WordPress site. HyperTaxonomy adds relevance scoring and synonym expansion when both are active, and proximity search when As the Crow Flies is active too.

= Core Features =

**External Identifiers**
* 21 built-in external identifier types: Wikidata, Wikipedia, GeoNames, OpenStreetMap, VIAF, ORCID, LCSH, MeSH, Getty AAT, Getty TGN, OpenAlex, schema.org, and more
* External Links panel on the term edit screen with identifier input and live autocomplete
* "See also" section on term archive pages (inline or list format) for enabled link types
* Restrict any link type to specific taxonomies
* Export/import all link type definitions, term identifiers, and delegated identity sources as JSON

**Link Suggestions**
* Visitor-facing form on term archive pages inviting a suggestion for an external link (shown below "See also"); automatically suppressed on terms with delegated identity
* Submissions stored as moderated WordPress comments — standard spam filtering and moderation workflow apply
* Review and accept at **Comments → Link Suggestions**, with context-aware row actions (accept, enable a matching link type, add a new link type, or edit the term)
* Per-term "Suggested identifiers" panel on the term edit screen for inline review without leaving the page
* Optional email notification to admins on each new submission

**Delegated Identity**
* Delegate a term's description to an authoritative term on any peer WordPress site, matched by slug
* Remote description replaces the local one on delegation; original is saved and restored on removal
* Synced automatically via background cron; manual refresh available on the term edit screen
* If the peer runs HyperTaxonomy with external link sharing enabled, identifier mappings also sync
* Redirect detection: when the remote term moves, review it in Site Health (follow the redirect, keep the current delegation, or end it) or auto-follow (configurable)
* Site Health integration surfaces pending redirects, unreachable sources, and not-found terms

**Shared Vocabularies**
* Mirror individual terms, hierarchy branches, or full taxonomies from any peer WordPress site
* When HyperTaxonomy is active locally, mirror all members of a local group in one step
* Terms are matched by slug, created locally when missing, renamed when the remote renames
* Kept in sync on a configurable schedule (twice daily, daily, or weekly)
* Manage sources at **Terms → Shared Vocabularies** — grouped by peer site and taxonomy
* Misplacement handling when the remote hierarchy changes: flag for review, link only, or re-parent

**WordPress Peer Post Fetching**
* Configure any WordPress site as a peer by creating a link type with Platform = *WordPress peer*
* Map local terms to peer terms by slug; TermConnect fetches posts from matching peer terms
* When the peer also runs HyperTaxonomy: scored requests; peer scores with its own search index
* When the peer is standard WordPress: client-side scoring using the same weighted formula
* Results from all peers merged into a single list, sorted by score, date, title, or relevance

**RSS/Atom Feed Aggregation**
* Create a feed link type with a configurable poll interval and post retention limit
* Map local terms to feed categories via a live category picker
* Posts accumulate across polls; categories never disappear once seen
* Feed posts are scored by category match alongside WordPress peer posts

**FOAF Peer Discovery**
* When a HyperTaxonomy-enabled peer returns `tconn_term_peers` in post responses, TermConnect caches those peer connections
* `foaf_depth` attribute on `[tconn_peer_posts]` follows discovered connections up to a configurable global cap
* Passively builds a richer peer network from a single configured starting point

**External Posts for HyperTaxonomy Consumers**
* TermConnect contributes external peer-site and feed posts to HyperTaxonomy's generic external-posts API (the `htax_term_external_posts` filter)
* Any consumer reads them via `htax_get_term_external_posts()` — for example WP-SKOS surfaces them as `foaf:Document` results in its document-search endpoint
* No configuration required, and TermConnect does not depend on or reference any specific consumer plugin

**Admin**
* **Terms → TermConnect Peer Sites** — enable/disable/reorder/add/edit/delete link types; per-site cache controls (Clear Cache, Poll Now)
* **Terms → Shared Vocabularies** — configure vocabulary mirror sources by peer site and taxonomy
* **Links column** on taxonomy term list tables — sortable link count per term, with filter dropdown
* **Settings → TermConnect** — enabled taxonomies, FOAF depth cap, blocked sites, cache TTLs, See Also format

= Shortcodes & Blocks =

**`[tconn_peer_posts]`** — Fetch and display related posts from configured peer WordPress sites and RSS/Atom feeds. Only renders on singular pages. Set `scope="all"` to also blend in this site's own matching posts (local site as a pseudo-peer); when HyperTaxonomy is active the local side is relevance-ranked via its search index.

```
[tconn_peer_posts]

[tconn_peer_posts orderby="date" per_page="3"]

[tconn_peer_posts foaf_depth="1" show_thumbnail="true"]

[tconn_peer_posts link_types="my-blog" taxonomy="post_tag"]
```

**`[tconn_peer_browse]`** — An interactive topic browser: visitors pick terms and see matching posts from this site and configured peers/feeds, updating live with a Load-more button. Match Any (OR) or All (AND); local site is just another source. Works on any page; on a term archive it starts with that term selected.

```
[tconn_peer_browse taxonomy="post_tag"]

[tconn_peer_browse taxonomy="post_tag" terms="javascript,react" match="all"]

[tconn_peer_browse columns="3" show_scope="true" show_sort="true"]
```

To blend peer/feed posts together with this site's own related posts in one block, set `scope="all"` on `[tconn_peer_posts]` (or the Peer Posts block's Source = Local + peers). When HyperTaxonomy is active the local side is relevance-ranked via its search index.

The **Peer Posts** and **Peer Browse** Gutenberg blocks are the block-editor equivalents of `[tconn_peer_posts]` and `[tconn_peer_browse]`, available in the block inserter under **TermConnect**.

= Key Attributes for [tconn_peer_posts] =

Key attributes: `link_types`, `taxonomy`, `match`, `scope` (`peers` or `all` to also blend in this site's own matching posts), `orderby` (including `peer:asc,relevance:desc` to group results by source), `foaf_depth`, `require_ht`, `peer_expand`, `days_before` and `days_after` (only posts published or updated within that many days before or after the current post), plus standard display attributes (`format`, `columns`, `show_thumbnail`, `meta`, etc.).

For the complete attribute reference, see [User Guide → Displaying Peer Posts](https://hypertaxonomy.org/termconnect/user-guide/displaying-peer-posts.html).

= See Also on Archives =

When a term has external identifiers set and the link type has **Show on archives** enabled, a "See also" section appears on the term's archive page.

Configure in **Settings → TermConnect → See Also**: global enable/disable, inline vs. list format, inline label text.

== Installation ==

= Automatic Installation =

1. Log into your WordPress admin
2. Go to **Plugins > Add New**
3. Search for "TermConnect"
4. Click **Install Now** and then **Activate**

= Manual Installation =

1. Upload plugin files to `/wp-content/plugins/termconnect/`
2. Activate through the Plugins screen
3. Go to **Settings → TermConnect** to select which taxonomies to enable
4. Go to **Terms → TermConnect Peer Sites** to enable link types and add peer site connections

= Optional =

Install **HyperTaxonomy** for enhanced scoring: synonym expansion, relevance-weighted term matching, and PowerSearch `near:` proximity operators when combined with As the Crow Flies.

== Developer Reference ==

For the complete PHP API, filters, REST API fields, and settings keys, see the Developer Reference at https://hypertaxonomy.org/termconnect/developer-reference/.

== Frequently Asked Questions ==

= Does this require HyperTaxonomy? =

No. All features work standalone: link type configuration, See Also on archives, peer post fetching, feed aggregation, shared vocabulary mirroring, and delegated identity. No plugin is required on any peer site for these features either.

HyperTaxonomy adds scored requests to peer sites, synonym expansion (`include_synonyms`), included-term expansion (`include_related`), and proximity search.

= How are peer posts scored without HyperTaxonomy? =

Client-side scoring: TermConnect checks each returned post's tag and category IDs against the resolved remote term IDs and ranks by a per-term weighted match (direct/synonym terms weighted higher than related ones, derived from your local relevance settings; when on a singular post, also weighted by how central each term is to that post). The formula matches what HyperTaxonomy uses server-side, so results from both types of peer are comparable within each source.

= How does FOAF work? =

When a HyperTaxonomy-enabled peer returns post results, each post's response includes `tconn_term_peers` — a list of WordPress peer connections declared by that peer site's terms. TermConnect caches these connections and uses them when `foaf_depth > 0` to discover and query peer sites that were never manually configured. This passively builds an expanding network from a small number of explicitly configured starting points.

= Can I use feed types without WordPress peers? =

Yes. Create a feed link type (Platform = RSS / Atom feed), map your terms to feed categories, and use `[tconn_peer_posts]` — it queries both WordPress peers and feed caches in the same request and merges results.

== Troubleshooting ==

**No peer posts appearing:** Verify (1) at least one link type with Platform = WordPress peer is enabled, (2) the current post's terms have peer slugs set on the term edit screen, (3) the peer site is reachable. Check **Terms → TermConnect Peer Sites** for per-site cache status.

**Feed posts not showing:** Verify the feed URL is correct and the poll has run (click Poll Now on the link types page). Check that the term's feed category is selected on the term edit screen.

**See also not appearing:** Verify (1) the link type has Show on archives enabled, (2) the term has an identifier set, (3) the taxonomy's Archive Customization feature is enabled in HyperTaxonomy (if HyperTaxonomy is active and enabled for the taxonomy).

**Autocomplete not working:** Supported external services (Wikidata, Wikipedia, LCSH, iNaturalist, and others) offer live autocomplete. For link types with no suggest API, the field accepts free-form text only.

= Where is the source code of the blocks? =

The block editor scripts in `blocks/*/build/` are compiled. Their source code and build setup (`npm install`, then `npm run build`) are in the plugin's repository: https://github.com/HyperTaxonomy/termconnect

== External services ==

TermConnect contacts outside services only for features the site owner sets up. Requests are sent from the site's server and identify themselves as `TermConnect/{version}`. No visitor data is sent, except as noted below for link suggestions.

**Identifier autocomplete.** When an editor types in a term's External Links field, the typed text is sent to the search service of that link type, to suggest identifiers. This happens only for link types the site owner has enabled, and only while an editor is typing.

* Wikidata, Wikipedia, Wikiquote, Wiktionary, Wikivoyage and Wikispecies, run by the Wikimedia Foundation: [Terms of Use](https://foundation.wikimedia.org/wiki/Policy:Terms_of_Use), [Privacy Policy](https://foundation.wikimedia.org/wiki/Policy:Privacy_policy)
* OpenStreetMap Nominatim (nominatim.openstreetmap.org): [Usage Policy](https://operations.osmfoundation.org/policies/nominatim/), [Privacy Policy](https://osmfoundation.org/wiki/Privacy_Policy)
* iNaturalist (api.inaturalist.org): [Terms of Use](https://www.inaturalist.org/pages/terms), [Privacy Policy](https://www.inaturalist.org/pages/privacy)
* GBIF (api.gbif.org): [Terms of Use](https://www.gbif.org/terms), [Privacy Policy](https://www.gbif.org/terms/privacy-policy)
* Library of Congress Subject Headings (id.loc.gov): [Legal](https://www.loc.gov/legal/), [Privacy Policy](https://www.loc.gov/legal/privacy-policy/)
* OpenAlex (api.openalex.org): [Terms of Service](https://openalex.org/terms), [Privacy Policy](https://openalex.org/OpenAlex_privacy_policy.pdf)
* A MediaWiki site the site owner adds as a custom link type: that wiki's own terms and privacy policy apply.

Other built-in link types (Grokipedia, Merriam-Webster, GeoNames, ORCID, VIAF, MeSH, Getty AAT and TGN, schema.org, GS1) have no autocomplete and are never contacted; TermConnect only builds links to them.

**Peer sites and feeds.** TermConnect requests the public REST API of each WordPress site, and the RSS or Atom feed of each feed, that the site owner adds at Terms → TermConnect Peer Sites. It does so to show their related posts, keep delegated terms and Shared Vocabularies in sync, suggest their terms and authors while an editor types, and detect whether they run TermConnect or HyperTaxonomy. Requests contain the term slugs, external identifiers or search text being looked up. With FOAF discovery turned on (a `foaf_depth` above 0, capped by Max FOAF Depth), TermConnect also queries peers of those peers, as reported by the peers themselves; sites listed under Blocked Sites are never contacted. These are sites the site owner chooses, so their own terms and privacy policies apply.

**Link suggestions.** When a visitor suggests a link for a term and admin notifications are on, and when an administrator reviews suggestions, TermConnect sends a request to the suggested URL's site to check whether it runs HyperTaxonomy. Only that site's address is used; nothing about the visitor is sent.

== Screenshots ==

1. [tconn_peer_browse] in action on the frontend — picking terms and browsing matching posts from this site and configured peers/feeds
2. TermConnect blocks in the post editor — a Peer Posts block with its settings and a live preview of a peer site's post
3. "See also" links and the link-suggestion button on a term archive
4. Term edit screen — the External Links panel with knowledge-base and peer-site identifiers
5. Delegated Identity on a term's edit screen — the term follows a peer site's term, its slug locked to the source's
6. Terms → TermConnect Peer Sites — configuring WordPress peers, RSS/Atom feeds, and link types
7. Terms → Shared Vocabularies — mirroring terms from a peer site
8. Comments → Link Suggestions — reviewing and accepting external-link suggestions
9. Tags list — the Links and Sync columns TermConnect adds, with External Links and Sync Status filters
10. Settings → General tab, showing per-taxonomy feature toggles

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
