# Changelog

Changes to `semitexa/os-apps` that a consuming application can notice. Sections are
`## <version> — <date>` (newest first); `## Unreleased` collects changes until the
next release tag. This file is machine-read by `update:changelog` and the OS
"What's new" surface — keep entries short and operator-facing.

## 2026.12.31.0130 — 2026-12-31

### Added
- The **Apps** window of Semitexa OS: every app of the site, what the site says about it, and who it is given to. The owner of the installation turns an app on, off or restricted; an admin of the site gives a restricted one to people and groups, and is shown only the apps that site has.
- **Groups**, from the same window: an admin keeps the groups of their site, the owner also those of every site. A group that carries permissions is the owner's alone.
- What one person opens on the site, and why: a link from every person the windows name.
- Five tools for the assistant and for `/mcp`, by the same rules: `apps_list`, `app_access_list`, `app_grant`, `app_revoke` and, for the owner, `app_site_state`. A machine credential uses them on `/mcp` with the `semitexa/api` of the same release or a newer one.
