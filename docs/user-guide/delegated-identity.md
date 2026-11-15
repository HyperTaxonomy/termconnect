---
title: Delegated Identity
parent: User Guide
nav_order: 6
---

# Delegated Identity
{: .no_toc }

Delegated identity lets a term defer its authoritative definition to a matching term on a peer WordPress site. The peer becomes the canonical source for the term's slug, name, description, and external links; changes on the remote are reflected locally on the next sync.

Users with the `manage_term_delegation` capability (Administrators and Editors by default) see the Delegated Identity panel on terms they can edit, and can delegate a term or end a delegation; other users who can edit the term see the synced fields locked. See [Roles & Permissions](roles-permissions.html).

The remote site only needs to run standard WordPress (REST API). No TermConnect installation is required on the remote. If the remote site runs TermConnect with **Share external links** on, external links are also pulled in and cached locally.

![A tag's edit screen with its Delegated Identity circled: the tag follows the same tag on a peer site, with its sync status and its slug locked](../assets/images/screenshots/delegated-identity.png)

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Setting up from term edit

1. Edit a term and find the **Delegated Identity** panel (above External Links).
2. Click **+** and select a peer site. Only [WordPress peer sites](peer-sites-feeds.html#wordpress-peer-sites) are listed.
3. TermConnect looks for a term with the same slug in the same taxonomy on that peer. If there isn't one, an error appears, and this term can't be delegated to that peer.
4. A preview shows the remote description and any external links.
5. Choose sync options (all on by default):
   - **Sync name from remote** replaces the local name with the remote name, and makes the name field read-only while delegation is active.
   - **Sync description from remote** replaces the local description with the remote description, and makes the description field read-only while delegation is active.
6. In a hierarchical taxonomy, **Track and sync descendant terms, including future ones added remotely** also mirrors the term's subtree. It's on by default.
7. Click **Delegate**. The selected fields are updated immediately, and later syncs keep them up to date.

## Changing sync options after delegation is active

Click the **Sync settings** button next to the active delegation pill to open a floating panel where you can toggle **Sync name** and **Sync description** independently. Changes take effect immediately; the page reloads to reflect the new read-only state of the affected fields. Turning one off restores the value the term had before delegation. These settings belong to the term, and syncs keep them. Editing a Shared Vocabulary source's own sync settings changes them for all of its terms.

Setting up delegation from term edit automatically creates or updates a vocabulary source entry visible in **Terms&nbsp;→ Shared Vocabularies**. Without descendant tracking, it appears under the **Individual Terms** tab (individual term, no subtree). With descendant tracking on, it appears under the **Term Hierarchies** tab (term as a branch root; descendants are synced).

If you delegate multiple terms to the same peer site in the same taxonomy with the same sync settings (Sync name and Sync description), they are collected into a single Shared Vocabulary entry — not one entry per term. If a Shared Vocabulary already exists for that peer site and scope but with different sync settings, a prompt appears below the Delegate button:

> *A Shared Vocabulary for this peer site already exists with: sync name: yes, sync description: no.*

Two buttons are offered:

- **Add to existing Shared Vocabulary** — the term joins the existing Shared Vocabulary and inherits its sync settings; your selected settings are superseded.
- **Create new Shared Vocabulary** — a separate Shared Vocabulary is created with your selected settings.

## Setting up via Shared Vocabularies

Delegation for many terms at once — entire taxonomies, hierarchy branches, or HyperTaxonomy [groups](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-groups.html) — is configured on the **Terms&nbsp;→ Shared Vocabularies** page. See [Shared Vocabularies](shared-vocabularies.html).

## What changes when delegation is active

- **Slug** is always locked to match the remote term. The slug field is read-only in the term edit screen and Quick Edit.
- **Name** (when Sync name is on): replaced with the remote name; field is read-only.
- **Description** (when Sync description is on): replaced with the remote description; field is read-only.
- **External links** — the External Links panel shows a merged view: locally-set pills (blue) and delegated-only pills (green, dashed border) appear together, sorted alphabetically. Two overlap cases: (1) **Same URL** — a single blue pill is shown with an ×; clicking ×&nbsp;clears the local value and the pill turns green without disappearing, since the delegated link is still present. (2) **Same site, different URL** — the local pill is shown at reduced opacity with an "Overridden by delegated link" tooltip, and the delegated URL appears as a separate green pill. Delegated-only pills (no local equivalent) have no ×&nbsp;button.
- **Remote term ID tracking** — after each successful sync, if the remote term's slug matched but its integer ID differs from the stored value (e.g. after a peer database migration), TermConnect updates the stored ID in both the term meta and the Shared Vocabularies roots entry. The remote term ID isn't shown in the admin screens. Shared Vocabulary syncs use it to recognize a renamed term, and **Check for rename** uses it too (see [below](#site-health-source-term-not-found)).
- The **Delegated Identity** panel shows the source as a pill (`[Peer site]: [remote-slug] ↗`) with the last sync time. A **Refresh now** link appears only for terms with no Shared Vocabulary source. Delegating from the term edit screen always creates a source, so for those terms, use **Sync now** on the Shared Vocabularies page.

All originals (name, description) are saved privately and restored when delegation is removed.

**Sync enforcement note:** The read-only fields are enforced in the standard admin UI. Changes made via the REST API, imports, or programmatic writes are not blocked — but will be overwritten back to the remote values on the next sync.

## Remote taxonomy

The remote term is always looked up in the same taxonomy as the local term. Cross-taxonomy delegation is not supported.

## Ending delegation

Click the ×&nbsp;button on the active delegation pill to open a confirmation panel. The panel lets you:

- **Restore local name** (shown only when Sync name is on) — reverts to the name the term had before delegation. On by default.
- **Restore local description** (shown only when Sync description is on) — reverts to the original description. On by default.
- **Keep external links for existing peer sites** — when checked, any external links that were pulled from the remote term are kept as local links after delegation ends. If a local link for the same site was previously suppressed by the delegated link, it is replaced by the delegated link (not restored); the delegated link wins and becomes the new local link for that platform. When unchecked, delegated links are discarded and any previously suppressed local links automatically become active again.

Whether delegation can be removed from the term edit screen depends on the vocabulary source that manages it:

| Source | ×&nbsp;shown | How to remove |
|---|---|---|
| Individual Terms tab or Term Hierarchies root | ✓ | Click × — removes delegation and source entry. If other sources of lower priority cover this term, the next one claims it on its next sync. |
| Taxonomies tab | — | Notice: "Shared vocabulary (taxonomy): *Tags* · Site B — Manage" |
| Remote Groups tab | — | Notice: "Shared vocabulary (group): *Group name* · Site B — Manage" |
| Local Groups tab | — | Notice: "Shared vocabulary (group): *Group name* · Site B — Manage" |
| Term Hierarchies descendant | — | Notice: "Shared vocabulary (hierarchy): *Tags: Root name* · Site B — Manage" |

When the source has a name, the notice shows it instead: "Shared vocabulary: *Name* (taxonomy · Site B) — Manage".

For terms whose ×&nbsp;is hidden, go to the linked Shared Vocabularies tab and remove the source or narrow its scope. After removing, the next priority source (by tab order: Taxonomies&nbsp;→ Remote Groups&nbsp;→ Local Groups&nbsp;→ Term Hierarchies&nbsp;→ Individual Terms) may claim the term on its next sync; repeat as needed.

## Merging and converting terms

A delegation and a term's external links are stored on the term, so when HyperTaxonomy [merges or converts terms](https://hypertaxonomy.org/hypertaxonomy/user-guide/merge-convert.html), what happens to them is a choice. On the Merge Terms and Convert Terms pages, TermConnect checks with the peers whether each delegated term's remote term still exists, and which Shared Vocabularies cover the terms involved, then shows the choices before anything changes. The **redirect stub** setting is shown there too and can still be changed: choices that need a stub, or no stub, follow it. With stubs, everything stays on the stubs by default.

**Merging.** For each source term that's delegated:

| Choice | What happens | Default |
|---|---|---|
| **Keep it on the redirect stub** | The stub, which keeps the source's name, slug and place in the hierarchy, takes over the delegation and redirects visitors to the target. A shared vocabulary keeps mirroring the remote term there, so nothing is recreated. Needs a stub | With a stub, unless the remote term no longer exists |
| **Move it to the target** | The target is delegated instead; its own name and description are kept, to restore if the delegation ends. Only when the target isn't delegated, and for only one source. For a term from a Taxonomies, Remote Groups, Term Hierarchies or Individual Terms source, the target also takes the remote slug (its archive address changes), so this needs no stub, which would keep that slug. When a vocabulary covers the target's slug, the page warns that its next sync delegates the target to its own term instead | Without a stub |
| **Let it end** | The delegation ends with the term. The page says what follows (below). When another vocabulary source covers the slug, this needs no stub: that source's next sync would delegate the stub again | When the remote term no longer exists, or no other choice is possible |

If a stub can't be created (a term with its name already exists), the choice made without stubs applies.

**Converting.** A delegation belongs to its taxonomy (the remote term is looked up in the same taxonomy on the peer), so it can't move to the new term:

- **The old term's delegation:** with a redirect stub, the old term stays in the old taxonomy as the stub and keeps its delegation (the default). It can also end there, unless another vocabulary source covers the slug. Without a stub, the delegation ends with the term.
- **The new term:** when the peer has a term with the same remote slug in the new taxonomy (for example because it converted its own), you can delegate the new term to it. This is the default when it's available. When a Shared Vocabulary in the new taxonomy covers the new term's slug, the page says that its next sync delegates the new term, and this choice isn't offered.

**What follows when a delegation ends.** A term's delegation records the one vocabulary source that claimed it: sources are checked in tab order, then row order, and the first one wins. Other sources skip the term while it's delegated. When the delegation ends, the next source that covers the slug, in that order, claims it on its next sync, and the page names it: a Taxonomies, Remote Groups or Term Hierarchies source creates the term again (with no posts) and delegates it, or delegates the stub that has its slug. Ending a delegation also removes the term's own row from an Individual Terms source, or its root from a Term Hierarchies source, which then stops mirroring that hierarchy. When no source covers the slug any more, the delegation simply ends. The page also warns when a peer can't be reached to check its vocabularies.

Users without `manage_term_delegation` don't get these choices: the page shows what happens to each delegation by default, as the redirect stub setting changes, and that is what happens.

**External links.** One choice covers the external links of all the terms being merged or converted. Users without `manage_term_links` see only the default:

| Choice | What happens | Default |
|---|---|---|
| **Leave them on the redirect stubs** | Each stub keeps the links of the term it replaces. Needs stubs | With stubs |
| **Move them to the target** or **to the new terms** | The target or new term gets the link types it doesn't have (when converting, of the types enabled in the new taxonomy). A link it already has isn't kept twice; links it can't take (another link of the same type, or a type its taxonomy doesn't allow) stay on the stubs, or are deleted without stubs | Without stubs |
| **Copy them, and leave them on the redirect stubs** | Both have them. Needs stubs | |
| **Delete them** | No term keeps them | |

The page reports what was done after the merge or conversion. Merges and conversions started outside these pages use the defaults, unless whatever started them asked for something else: conversions by the Categories to Tags Converter use the defaults, while [merge proposals](shared-vocabularies.html#merge-proposals) move the links to the replacement term. A term converted back to its stub gets its links back.

## External links from the remote term

When the remote site runs TermConnect with **Share external links** on, its external links are cached locally as delegated links. They appear in the merged External Links panel and in the `tconn_links` REST field, which lets other peer sites match this term by shared external links without configuring a slug.

A peer running HyperTaxonomy also reports in the same response whether the term redirects elsewhere, so redirects and external links are checked together.

## Redirect detection

When a remote term is detected as a HyperTaxonomy [redirect](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-relationships.html#redirects) (via `htax_redirect` in the REST response), it is queued for admin review in **Site Health&nbsp;→ TermConnect delegated identity**, which shows where the source moved and offers three actions:

- **Follow redirect** — point the delegation at the new remote term, keeping the delegation's settings (name/description syncing, descendants) and the backed-up original name and description.
- **Keep current delegation** — dismiss this redirect. TermConnect stops raising it; if the remote term later redirects somewhere *else*, the new target is queued again. The term edit screen shows the status as *Remote term redirected — current delegation kept*.
- **End delegation** — remove the delegation and restore the term's original name and description.

The review entry also clears on its own when the remote term stops redirecting, when the term is re-delegated or its delegation ends, or when the term is deleted. With **Auto-accept redirects** on (**Settings&nbsp;→ TermConnect&nbsp;→ Shared Vocabularies**), the delegation follows the redirect automatically instead, within the same taxonomy. It follows chains of redirects only with **Auto-follow chain redirects** on. Delegations managed by a Shared Vocabulary are not followed from Site Health — the vocabulary source decides which remote term they track, so update it on **Terms&nbsp;→ Shared Vocabularies**.

## Site Health: source term not found

When a delegated term's remote source returns a not-found response, the Site Health **TermConnect delegated identity** test lists it under **Source term not found**. A renamed remote term can show up here because term refreshes look it up by slug. The next Shared Vocabulary sync finds it by ID, and renames the local term to match. To check sooner, click **Check for rename** next to the entry, which looks up the remote term by its stored ID. No remote call is made until you click. The probe returns one of three outcomes:

| Outcome | Condition | Actions offered |
|---------|-----------|-----------------|
| **A — term gone** | Remote term not found by ID either | End delegation |
| **B — renamed, slug free** | Remote term found; new slug is not taken locally | Re-link and rename local slug · Add as external link · End delegation |
| **C — renamed, slug taken** | Remote term found; new slug already belongs to another local term | Delegate that local term instead · Add as external link on this term · Add as external link on the other term · End delegation |

**Re-link and rename local slug** (outcome B): renames the local term's slug to the remote's new slug and resumes normal sync. The full sync runs immediately.

**Delegate that local term instead** (outcome C): removes delegation from the not-found term and sets up fresh delegation on the local term that already holds the new slug. Fetches remote data first; reports an error if the remote term moved again before the action completed.

**Add as external link** (outcomes B and C): removes delegation from the not-found term and stores the remote term as a peer link on the chosen local term. The remote slug does not need to match the local term's slug — the link is indexed by site, not slug.

## Scheduled refresh

TermConnect checks delegated terms twice daily, and refreshes those older than the **Shared Vocabularies** cache setting (one day by default). Use the **Re-sync All** button in **Settings&nbsp;→ TermConnect&nbsp;→ Cache** to refresh all delegated terms immediately. It updates terms that are already delegated, and doesn't add terms or change the hierarchy, which only a Shared Vocabulary sync does. On a large site it can stop at a time limit; click it again to continue.
