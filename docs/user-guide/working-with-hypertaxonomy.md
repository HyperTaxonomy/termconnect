---
title: Working with HyperTaxonomy
parent: User Guide
nav_order: 8
---

# Working with HyperTaxonomy

TermConnect works on any WordPress site. When [HyperTaxonomy](https://hypertaxonomy.org/hypertaxonomy/) is active too, the features below become available.

- **Better-ranked peer posts.** Peers running HyperTaxonomy score posts with their own search index, using term weights that TermConnect derives from your local [relevance settings](https://hypertaxonomy.org/hypertaxonomy/user-guide/plugin-settings.html#search-tab), and with `scope="all"`, local posts are ranked by relevance too. See [Displaying Peer Posts](displaying-peer-posts.html#tconn_peer_posts-shortcode).
- **Relationship delegation and Remote Groups.** A shared vocabulary can also bring in the source's [term relationships](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-relationships.html), and the Remote Groups tab mirrors a HyperTaxonomy [term group](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-groups.html) from a peer, which needs HyperTaxonomy on both sites. See [Relationship delegation](shared-vocabularies.html#relationship-delegation) and [Scope tabs](shared-vocabularies.html#scope-tabs).
- **Relationship types from peers.** **Terms&nbsp;→ Term Relationship Types** gets a **Discover Relationship Types from Peer** section when you have a WordPress peer, for importing a peer's custom relationship types.
- **Redirect detection.** A peer running HyperTaxonomy reports when a delegated term now [redirects](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-relationships.html#redirects) elsewhere, and the change waits for your review in Site Health. See [Redirect detection](delegated-identity.html#redirect-detection).
- **"See also" inside descriptions.** When HyperTaxonomy [shows a term's description](https://hypertaxonomy.org/hypertaxonomy/user-guide/per-term-settings.html#archive-descriptions) on its archive, the "See also" section appears at the end of it. See [Archives & Suggestions](archives-suggestions.html#see-also-on-archives).
- **Merges and conversions keep external links and delegations.** When HyperTaxonomy [merges or converts terms](https://hypertaxonomy.org/hypertaxonomy/user-guide/merge-convert.html), the Merge Terms and Convert Terms pages ask what happens to the terms' external links and delegated identities: by default they stay on the redirect stubs, or move to the remaining or new term without stubs. See [Merging and converting terms](delegated-identity.html#merging-and-converting-terms).

For developers, the HyperTaxonomy hooks TermConnect uses are described in the Developer Reference: [Actions & Filters](../developer-reference/actions-filters.html#term-uris-for-other-plugins) covers `htax_term_uris`, `htax_term_external_posts`, `htax_peer_sites`, the merge and conversion actions and their check step, and `htax_sync_remote_relationship_types`; the [External Documents API](../developer-reference/external-documents.html) covers how peer posts reach other plugins; and the [Peer Fetch API](../developer-reference/peer-fetch-api.html) and [REST API](../developer-reference/rest-api.html) cover the `X-HyperTaxonomy` header and the `tconn_term_peers` field.
