---
title: File Structure & Loading
parent: Architecture
nav_order: 1
---

# File Structure & Loading
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## File Structure

```
termconnect/
├── LICENSE                                     # GPLv2
├── README.md                                   # Overview and documentation links
├── readme.txt                                  # WordPress.org readme
├── termconnect.php                             # Main plugin file: header, constants and bootstrap
├── uninstall.php                               # Uninstall handler
├── assets/
│   ├── css/
│   │   ├── tconn-peer-browse.css                  # Styles for [tconn_peer_browse] — the interactive topic browser.
│   │   ├── tconn-post-list.css                    # Shared base layout for TermConnect post lists.
│   │   ├── tconn-suggest-link.css                 # "See also" row and "Suggest a related concept" form on term archives.
│   │   └── tconn-term-edit.css                    # TermConnect — Term Edit: External Links component
│   └── js/
│       ├── tconn-di-health.js                     # TermConnect — Site Health: delegated identity rename check and recovery actions
│       ├── tconn-external-posts.js                # Load more button for [tconn_peer_posts]
│       ├── tconn-peer-browse.js                   # Interactive topic browser for [tconn_peer_browse].
│       ├── tconn-peer-sites-pane.js               # Peer Sites screen: add/edit pane (data from tconn_enqueue_page_script())
│       ├── tconn-peer-sites-poll.js               # Peer Sites screen: feed Poll Now buttons
│       ├── tconn-shared-vocabularies.js           # Shared Vocabularies screen: tabs, drag-drop order, source form, sync and merge actions
│       ├── tconn-suggest-link.js                  # "Suggest a related concept" form on term archives.
│       ├── tconn-term-edit-links.js               # Term edit screen: External Links field (link types, identifier autocomplete, feed categories)
│       ├── tconn-term-edit.js                     # TermConnect — Term Edit: Delegated Identity inline UI
│       ├── tconn-term-list-filters.js             # Term list screen: Links/Sync filter dropdowns beside the search form
│       └── tconn-unsaved-guard.js                 # Warns before leaving a page with unsaved changes in a form[data-tconn-unsaved-guard] (Settings page)
├── blocks/
│   ├── peer-browse/
│   │   ├── block.json                          # Block metadata: attributes, scripts and styles
│   │   └── build/                              # Compiled block assets (committed; the plugin works without npm)
│   └── peer-posts/
│       ├── block.json                          # Block metadata: attributes, scripts and styles
│       └── build/                              # Compiled block assets (committed; the plugin works without npm)
├── includes/
│   ├── bootstrap.php                           # TermConnect bootstrap — loads all plugin files.
│   ├── admin/
│   │   ├── class-admin.php                     # TermConnect admin — menu registration and admin-level hooks.
│   │   ├── delegated-identity-ajax.php         # Delegated Identity — AJAX handlers.
│   │   ├── delegated-identity-edit.php         # Delegated Identity — term edit/add screen field.
│   │   ├── delegated-identity-health.php       # Delegated Identity — WordPress Site Health integration.
│   │   ├── export-import.php                   # TermConnect Export / Import handlers.
│   │   ├── peer-sites-admin.php                # Peer Sites Admin — Terms → TermConnect Peer Sites
│   │   ├── settings.php                        # TermConnect Settings page — Settings → TermConnect.
│   │   ├── shared-vocabularies-ajax.php        # Shared Vocabularies — AJAX handlers.
│   │   ├── shared-vocabularies.php             # Shared Vocabularies — admin page (Terms → Shared Vocabularies).
│   │   ├── shared-vocabulary-sync.php          # Shared Vocabulary Sync — sync a remote WordPress taxonomy into the local site.
│   │   ├── suggested-links-admin.php           # Suggested Links — admin UI
│   │   ├── term-edit.php                       # Term edit screen — External Links field.
│   │   └── term-list.php                       # Term list column, sortable, and filter for External Links.
│   ├── core/
│   │   ├── delegated-identity.php              # Delegated Identity
│   │   ├── display.php                         # Frontend display — "See also" section on term archives and Gutenberg block render callbacks.
│   │   ├── external-posts.php                  # External Posts Platform
│   │   ├── feed-platform.php                   # Feed Platform
│   │   ├── helpers.php                         # Shared utilities: remote requests and peer headers, JSON fetching, origin parsing, MySQL locks, form nonces.
│   │   ├── peer-site-health.php                # Peer Site Health Tracking
│   │   ├── rest-api.php                        # TermConnect REST API.
│   │   ├── settings.php                        # TermConnect settings needed in every context (front end, cron, REST).
│   │   ├── suggested-links.php                 # External Identifier Suggested Links
│   │   └── term-links.php                      # Term Links
│   ├── integration/
│   │   ├── class-convert-identity.php          # Delegations and external links in HyperTaxonomy term conversions.
│   │   ├── class-hypertaxonomy-integration.php # HyperTaxonomy integration for TermConnect.
│   │   ├── class-merge-identity.php            # Delegations in HyperTaxonomy term merges.
│   │   ├── class-operation-identity.php        # Base of the merge and conversion classes: what a delegation is, shared check step parts.
│   │   └── class-vocabulary-coverage.php       # Which Shared Vocabulary sources would claim a term.
│   └── shortcodes/
│       ├── class-external-post-list.php        # External Post List Shortcodes
│       └── class-peer-browse.php               # Interactive cross-network topic browser.
└── languages/                                  # Translation template and translations; .mo and .json are build output
```

## Loading Sequence

### 1. Main file (`termconnect.php`)

1. Define `TCONN_PLUGIN_DIR`, `TCONN_PLUGIN_URL`, `TCONN_VERSION` and `TCONN_PLUGIN_BASENAME`.
2. Register the activation and deactivation hooks.
3. Load translations on `init`.
4. Require `includes/bootstrap.php` on `plugins_loaded` at priority 20, so other plugins, including HyperTaxonomy, have loaded first.

### 2. Bootstrap (`includes/bootstrap.php`)

1. **Core, always:** `helpers.php`, `settings.php`, `term-links.php`, `feed-platform.php`, `peer-site-health.php`, `external-posts.php`, `display.php`, `rest-api.php`, `delegated-identity.php` and `suggested-links.php`, from `includes/core/`.
   `core/settings.php` holds `TConn_Settings::get_enabled_taxonomies()`, needed on the front end, in cron and in REST requests; the settings screen is `TConn_Settings_Page` in `admin/settings.php`.
2. **`includes/admin/shared-vocabulary-sync.php`:** in admin, AJAX and cron requests only.
3. **The admin files:** in admin and AJAX requests only, followed by `TConn_Admin::register()`.
4. **`includes/integration/class-hypertaxonomy-integration.php`, `class-vocabulary-coverage.php`, `class-operation-identity.php`, `class-merge-identity.php` and `class-convert-identity.php`, always.** They hook HyperTaxonomy's filters and actions, which do nothing while HyperTaxonomy is inactive.
5. **The shortcode classes:** `[tconn_peer_posts]` and `[tconn_peer_browse]`.

### Activation and deactivation

- **Activation** (`tconn_plugin_activate()`) schedules `tconn_refresh_identity_caches` (twice daily) and `tconn_sync_shared_vocabularies` (hourly), removes stale entries from the shared vocabulary review queues, adds the `tconn_link_reverse` index to the term meta table, and sets `tconn_feed_reschedule` so feed polling is scheduled again on the next load. On network activation it does this on every site of the network, and `tconn_initialize_new_site()` (`wp_initialize_site`) does it for sites created while the plugin is network-active.
- **Deactivation** (`tconn_plugin_deactivate()`) unschedules both events and every `tconn_feed_poll` event, on every site when network-deactivated.
