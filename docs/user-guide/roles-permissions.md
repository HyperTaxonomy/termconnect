---
title: Roles & Permissions
parent: User Guide
nav_order: 10
---

# Roles & Permissions

TermConnect defines two capabilities for working on terms. Activation adds them to the Administrator and Editor roles, and deactivation removes them. Each applies only to terms the user can edit; WordPress decides that from the taxonomy (for Categories and Tags, `manage_categories`, which Editors and Administrators have by default).

| Capability | Default roles | Controls |
|------------|--------------|----------|
| `manage_term_links` | Administrator, Editor | A term's **External Links** field, its lookups and its **Suggested identifiers** panel, and reviewing [link suggestions](archives-suggestions.html#link-suggestions) at **Comments&nbsp;→ Link Suggestions**. Also the external links choice on HyperTaxonomy's Merge Terms and Convert Terms pages |
| `manage_term_delegation` | Administrator, Editor | A term's [Delegated Identity](delegated-identity.html) panel: delegating the term to a peer site, its sync settings, refreshing it, and ending the delegation. Also the delegation choices on HyperTaxonomy's Merge Terms and Convert Terms pages |

These capabilities aren't derived from `manage_categories` or `manage_options`, so a role has only what it has been granted. If you remove one from Editor, editors lose that feature, and a custom role that should use these features needs them added.

Everything that applies to the whole site stays with administrators (`manage_options`): [Peer Sites](peer-sites-feeds.html) and link types, [Shared Vocabularies](shared-vocabularies.html), [Settings&nbsp;→ TermConnect](plugin-settings.html), [Export & Import](export-import.html), **Re-sync All** delegated terms, and the delegation reviews in **Site Health**. A link suggestion that needs a link type set up first can be acted on only by an administrator.

Without `manage_term_links`, the External Links field isn't shown and the term's links are kept as they are when it's saved. Without `manage_term_delegation`, the Delegated Identity panel isn't shown; a delegated term's synced fields are still locked. When a user without `manage_term_links` or `manage_term_delegation` merges or converts terms, the Merge Terms and Convert Terms pages show what happens to the terms' external links or delegations by default instead of a choice, and that is what happens. Creating the redirect stubs there needs HyperTaxonomy's `manage_term_redirects`.

**Example:**

```php
if ( current_user_can( 'manage_term_delegation' ) && current_user_can( 'edit_term', $term_id ) ) {
    // Show delegation controls for this term.
}
```

To give the capabilities to another role, for example Author, run this once (from a small plugin or WP-CLI's `wp eval`):

```php
$role = get_role( 'author' );
$role->add_cap( 'manage_term_links' );
```

Authors can't edit categories or tags by default, so they also need the right to edit the terms.
