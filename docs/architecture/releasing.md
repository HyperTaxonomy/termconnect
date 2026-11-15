---
title: Releasing
parent: Architecture
nav_order: 5
---

# Releasing
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Versions and releases

TermConnect follows semantic versioning: a patch release for fixes, a minor release for new features, a major release for breaking changes. Every change that ships is released under a new version.

1. Run `bash utils/bump-version.sh x.y.z`. It sets the version in the plugin header (`Version:`), in `TCONN_VERSION` and in `readme.txt` (`Stable tag:`), adds an empty `= x.y.z =` changelog entry, and regenerates the translation template. New code carries the same version in its `@since` tags.
2. Fill in the changelog entry in `readme.txt`, and add one under `== Upgrade Notice ==` when site owners need to act.
3. Commit, tag the commit `vx.y.z`, push the commit and the tag, and publish a GitHub release for the tag.

Publishing the release runs `.github/workflows/deploy-wporg.yml`, which:

- checks that the tag, the plugin header, `TCONN_VERSION`, the `Stable tag` and the changelog all name the same version, and stops if they don't;
- builds the plugin with `utils/package.sh`, the one definition of what ships;
- once the plugin is on WordPress.org, commits the build to SVN `trunk/`, copies it to `tags/x.y.z/`, and publishes the listing assets from `.wordpress-org/` to `assets/`;
- attaches the same zip to the GitHub release.

To try a release without publishing it, run the workflow by hand (Actions → Deploy to WordPress.org → Run workflow) with the tag and **Dry run** checked. Deploying to WordPress.org needs the repository secrets `SVN_USERNAME` and `SVN_PASSWORD` (the SVN password generated under Account & Security in the WordPress.org profile); without them, a release only gets the zip attached.

## Listing assets

The images on the WordPress.org plugin page live in `.wordpress-org/`. They are not part of the plugin: `utils/package.sh` leaves the folder out, and the release workflow publishes it to SVN `assets/`, next to `trunk/`. Everything in the folder is published, so keep only listing images there.

| File | Purpose |
|------|---------|
| `icon-128x128.png` | Plugin icon, standard resolution |
| `icon-256x256.png` | Plugin icon, retina |
| `icon.svg` | Plugin icon, scalable (optional; used in place of the PNGs when present) |
| `banner-772x250.png` | Plugin page banner, standard resolution |
| `banner-1544x500.png` | Plugin page banner, retina |
| `screenshot-1.png`, `screenshot-2.png`, ... | Screenshots, numbered to match the `== Screenshots ==` section in `readme.txt` (caption N in the readme corresponds to `screenshot-N.png`) |

This plugin has both icon sizes, both banner sizes and ten screenshots.
