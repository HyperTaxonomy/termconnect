---
title: Plugin Settings
parent: User Guide
nav_order: 3
---

# Plugin Settings
{: .no_toc }

Every setting at **Settings&nbsp;→ TermConnect**, and the cache tools on its Cache tab. Peer sites and feeds themselves are set up at **Terms&nbsp;→ TermConnect Peer Sites**; see [Peer Sites & Feeds](peer-sites-feeds.html).

If you try to leave the settings page with unsaved changes, the browser asks you to confirm first.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## General

![TermConnect's General settings: enabled taxonomies, See Also and identifier suggestions](../assets/images/screenshots/settings-general.png)

- **Enabled Taxonomies** — see [Getting started](../#enabled-taxonomies).
- **See Also** and **Identifier Suggestions** — see [Archives & Suggestions](archives-suggestions.html).

## Peer Sites

| Setting | Description | Default |
|---------|-------------|---------|
| **Max FOAF Depth** | Number of hops beyond directly configured peer sites ([when to raise it](concepts.html#max-foaf-depth)). `0` = configured sites only. Each shortcode's `foaf_depth` is capped at this value. | `1` |
| **Blocked Sites** | Domains never to query, one per line. A domain also blocks its subdomains. | *(empty)* |

![TermConnect's Peer Sites tab: maximum FOAF depth and blocked sites](../assets/images/screenshots/settings-peer-sites.png)

## Shared Vocabularies

| Setting | Description | Default |
|---------|-------------|---------|
| **Auto-accept redirects** | Follow a remote term's redirect automatically instead of queuing it for review. See [Delegated Identity](delegated-identity.html). | Off |
| **Auto-follow chain redirects** | Also follow a redirect whose target is itself a redirect. | Off |
| **Max chain depth** | How many redirects to follow in a chain, from 1 to 5. | `3` |

The tab also links to the **redirect review queue** in **Site Health**, where redirects that weren't accepted automatically wait for review. See [Delegated Identity](delegated-identity.html).

![TermConnect's Shared Vocabularies tab: the redirect review queue link and the redirect options](../assets/images/screenshots/settings-shared-vocabularies.png)

## Cache

| Setting | Description | Default |
|---------|-------------|---------|
| **Peer Site Status** | How long to cache whether each peer runs HyperTaxonomy, and FOAF peer data, in seconds. | `86400` |
| **External Post Lists** | How long to cache post lists fetched from peer sites, in seconds. | `3600` |
| **Shared Vocabularies** | How often delegated term data is refreshed from source sites, in seconds. | `86400` |

The Cache tab also has these tools:

- **Clear All Peer Cache** purges all peer-related cached data: post lists, term ID lookups, HyperTaxonomy status detection, and FOAF discovery data. Individual peer site and feed caches can be cleared from **Terms&nbsp;→ TermConnect Peer Sites**.
- **Clear FOAF Cache** purges only FOAF discovery data. FOAF connections are rediscovered automatically on the next peer post fetch.
- **Re-sync All** immediately refreshes names, descriptions and external links for all delegated terms, ignoring the cache setting.

![TermConnect's Cache tab: three cache durations with the Clear All Peer Cache, Clear FOAF Cache and Re-sync All buttons](../assets/images/screenshots/settings-cache.png)

## Advanced

| Setting | Description | Default |
|---------|-------------|---------|
| **Share external links** | Include each term's external identifiers and peer site links in REST responses for requests from other TermConnect sites. | On |
| **Terms menu position** | Show the **Terms** menu directly below **Posts** instead of after the core WordPress menus. Applies when TermConnect adds the menu, that is when HyperTaxonomy isn't active. With HyperTaxonomy active the checkbox is disabled and HyperTaxonomy's own setting decides. Developers can use the `tconn_admin_menu_position` filter. | Off |
| **Delete all data** | See [Deactivation & Uninstall](deactivation-uninstall.html#deleting-the-plugin). | Off |

![TermConnect's Advanced tab: sharing external links over REST, the Terms menu position, and deleting all data on uninstall](../assets/images/screenshots/settings-advanced.png)
