# TermConnect

*Vocabulary without borders*

TermConnect connects WordPress taxonomy terms to the global web of knowledge. Attach identifiers from Wikidata, Wikipedia or any MediaWiki-powered site, GeoNames, LCSH, and 21 built-in reference sources in all, or to terms from any peer WordPress site, RSS or Atom feed. Delegate term definitions to authoritative sources. Mirror shared vocabularies from peer sites. Pull related content from a network of peers and FOAF-style beyond, using shared terms as the matching key.

The result is a decentralized web of WordPress sites that share vocabulary, surface related content, and defer to authoritative sources — without any central coordination.

Works with any WordPress site. When [HyperTaxonomy](https://wordpress.org/plugins/hypertaxonomy/) is also active, scoring gains relevance weighting and synonym expansion, plus proximity search when As the Crow Flies is active too; TermConnect contributes its identifier data to HyperTaxonomy's abstraction layer so integrations like WP-SKOS work without depending on TermConnect directly.

## Features

- **🆔 External Identifiers** — Attach Wikidata IDs, GeoNames codes, LCSH headings, and 18 more built-in types (21 in all) to any term, with live autocomplete. Generates a "See also" section on term archives and powers cross-site term matching.
- **🔗 Link Suggestions** — Visitors suggest external links from term archives; suggestions arrive as moderated comments, reviewed at Comments → Link Suggestions or on the term edit screen.
- **🪪 Delegated Identity** — Delegate a term's description to an authoritative term on any peer WordPress site, matched by slug. Synced automatically; if the peer runs HyperTaxonomy with external link sharing enabled, identifier mappings sync too.
- **📖 Shared Vocabularies** — Mirror individual terms, hierarchy branches, or full taxonomies from peer sites into your local vocabulary. Terms are created as needed, renamed when the remote renames, and kept in sync on a schedule.
- **🌐 Related Posts from Peer Sites** — Fetch related posts from WordPress peer sites using shared terms as the matching key, scored and merged into one list; no plugin required on the peer. Discovers more peers through the sites you already follow (friend-of-a-friend, FOAF). The `[tconn_peer_browse]` topic browser lets visitors pick terms and see matching posts from this site and peers.
- **📡 RSS/Atom Feeds** — Poll feeds, map local terms to feed categories, and merge feed posts with peer posts.
- **🖥️ Export / Import** — JSON backup and restore of link type definitions, per-term identifiers, and delegated identity sources.

## Requirements

| Item | Version |
|------|---------|
| WordPress | 6.6+ |
| PHP | 7.4+ |
| MySQL | 5.7+ (MariaDB 10.3+) |

## Working with HyperTaxonomy

TermConnect works on its own. With [HyperTaxonomy](https://wordpress.org/plugins/hypertaxonomy/) active too:

- **Relevance ranking** of this site's own posts in blended results and the topic browser, through HyperTaxonomy's search index
- **Scored requests to HyperTaxonomy peers**, which can also expand synonyms and included terms
- **Group mirroring** — mirror all members of a local Term Group in one step
- **Peer discovery** — HyperTaxonomy peers report the peer connections of their terms
- **🧩 External posts for other plugins** — TermConnect contributes peer-site and feed posts and its identifier data to HyperTaxonomy's generic APIs, so integrations like WP-SKOS work without depending on TermConnect directly
- **Proximity search and location-based peer term matching** with [As the Crow Flies](https://wordpress.org/plugins/as-the-crow-flies/) active too

## Shortcodes & Blocks

| Shortcode | Block | Purpose |
|-----------|-------|---------|
| `[tconn_peer_posts]` | `termconnect/peer-posts` | Related posts from configured peer sites and feeds for the current post (optionally blend in local via `scope="all"`) |
| `[tconn_peer_browse]` | `termconnect/peer-browse` | Interactive topic browser: visitors pick terms, see matching posts from this site + peers |

To blend peer/feed posts together with this site's own related posts in one block, set `scope="all"` on `[tconn_peer_posts]` (or the Peer Posts block's Source = Local + peers).

## Documentation

Full documentation is published at [hypertaxonomy.org/termconnect](https://hypertaxonomy.org/termconnect) (source in [`docs/`](docs/)):

- [Why TermConnect](docs/why-termconnect.md) — why terms need an identity to connect across sites, and what delegating a definition means.
- [User Guide](docs/user-guide/index.md) — concepts and when a peer network makes sense, peer sites and feeds, every setting, the peer-post shortcodes and blocks, See Also and link suggestions, delegated identity, shared vocabularies, working with HyperTaxonomy, export and import, and deactivation and uninstall.
- [Developer Reference](docs/developer-reference/index.md) — the Term Links API, actions and filters, REST API fields, the Peer Fetch API, the External Documents API (contributing external posts via HyperTaxonomy's generic API), and the settings reference.
- [Architecture](docs/architecture/index.md) — file structure and loading, function and hook references, and data storage. Coding standards for the whole suite are in HyperTaxonomy's [Contributing guide](https://hypertaxonomy.org/hypertaxonomy/architecture/contributing.html).

## Translations

TermConnect is translation-ready. Once it is on WordPress.org, it is translated on translate.wordpress.org, and WordPress installs the translations as language packs, for the PHP and the JavaScript strings alike.

`languages/` holds the translation template, `termconnect.pot` (regenerated by [`utils/make-pot.sh`](utils/make-pot.sh)), and translations kept for import into translate.wordpress.org. They aren't part of the plugin package. To try a translation on a local site, build it as a language pack: `bash utils/build-language-pack.sh <site>/wp-content/languages/plugins`.

## License

GPLv2 or later — https://www.gnu.org/licenses/gpl-2.0.html
