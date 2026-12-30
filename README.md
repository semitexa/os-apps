# Semitexa OS Apps

`semitexa/os-apps`

The Apps window of Semitexa OS: which apps a site has, whether each is on, off or restricted there, and which people and groups open it.

## Install

Not included by the installer. Add it to an existing project from the project root:

```bash
docker compose run --rm --no-deps --user "$(id -u):$(id -g)" app composer require semitexa/os-apps
bin/semitexa server:restart
```

It depends on `semitexa/os` and `semitexa/platform-user`; Composer installs them with it. It adds no table: what it shows and changes is kept by `semitexa/platform-user`.

## What it provides

- The **Apps** OS app at `/os/app/apps`, for the owner of the installation and the admins of a site. It is an app like any other: the owner may turn it off on a site, and then its admins change nothing there either.
- Tools for the assistant and `/mcp`: `apps_list`, `app_access_list`, `app_grant`, `app_revoke`, and `app_site_state` for the owner. On `/mcp` a machine credential of the installation acts as its owner, and one bound to a site as that site's admin; a personal access token does not get these tools.

## Who may do what

| | Owner of the installation | Admin of a site | Editor, member, personal token |
|---|---|---|---|
| See the apps and who has them | every site, one at a time | their own site | no |
| Turn an app on, off or restricted | yes | no | no |
| Give a restricted app to a person or a group, take it back | yes | on their own site | no |
| Create, rename and fill a group | yes, also one for every site | on their own site | no |
| Touch a group that carries permissions | yes | no | no |

An admin is shown the apps of their site: those of a module the site has, and those the owner turned on or restricted there. An app of another site, a group the owner keeps and an account of another site are not named to them.

A grant opens an app and gives nothing else: it does not lift anybody over their role, so an app for administrators is not given to an editor, nor one for the staff to a member, and the app's own permissions are asked as before. It counts while the app is **restricted**.

## Remove

Take the package out with Composer. What was set and granted stays in force and can still be changed from the command line (`app:site`, `app:grant`, `app:revoke`).

## Documentation

App Access per Site: https://semitexa.com/docs/platform/app-access

## License

MIT, see [LICENSE](LICENSE).
