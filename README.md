# xe-journal

A private journal for the person signed in to the computer: write entries, file them in notebooks, and open
several at once, each in a window of its own (write today's entry in one, read last week's in another). It's a
[phpxe-desktop](https://github.com/acidtumbleweed/phpxe-desktop) app built on
[xepress](https://github.com/acidtumbleweed/xepress) in its desktop mode.

![The journal](docs/screenshots/entry.png)

## What it does

- **No account, no password.** The first start sets the journal up by itself and opens it for you: the computer's
  own sign-in is the gate. Nothing leaves the computer (email is off, updates come through xe-market).
- **An optional lock.** Manage the journal → Site → App lock sets a passphrase. The journal then asks for it each
  time it starts and after **Lock**.
- **Windows of their own.** "＋ New entry", "✎ Edit" and "⧉ Open in a window" open a window (or bring the open one
  forward). Save in one window and the others showing that entry reload; an editor open on the same entry says it
  changed, and a save over a newer version is refused once, so nothing is overwritten silently.
- **Notebooks.** Days, Ideas and Lists to start with (xepress categories; one level of sub-notebooks).
- **The journal theme** (themes/journal): a paper page with a notebook sidebar, optional ruled lines, its own
  colours and fonts in Manage the journal → Appearance.
- Everything else xepress does: pictures and files, pages, search, import and export (Tools → Import & export keeps a
  copy of the whole journal as a .zip).

Its data lives in `~/.local/share/com.acidtumbleweed.xejournal/` (storage = the database and settings, uploads,
build = the compiled screens).

## How it's made

This repository holds only xe-journal's own parts. xepress is pinned, not copied:

| File | What it is |
|---|---|
| `xepress.ref` | The xepress commit (or tag) the app ships with |
| `phpxe-desktop.json` | The app's manifest: id, window, env (desktop mode, the journal theme and content), build (bundled PHP, packed) |
| `icon.png` | The app's icon |
| `themes/journal/` | The journal theme (theme.json, components, assets) |
| `content/journal/` | What a new journal starts with (notebooks, the welcome entry, the theme's layout) |
| `bin/prepare.sh` | Makes `app/`: xepress at `xepress.ref` + the parts above + `composer install --no-dev` |
| `bin/update-xepress` | Moves `xepress.ref` to the newest xepress release (or the tag/commit given) and runs prepare |
| `bin/release.sh` | prepare, then `phpxe-desktop build app` (signed on Actions) |
| `tests/run.php` | The tests |

```bash
bin/prepare.sh
```

```bash
phpxe-desktop run app
```

`XEPRESS_REPO=/path/to/xepress bin/prepare.sh` uses a local xepress checkout instead of GitHub.

### Taking a newer xepress

```bash
bin/update-xepress
```

It picks the newest `v*` tag of xepress (or `bin/update-xepress v0.4.0`, or a commit), writes it to `xepress.ref`
and prepares `app/`. Run the tests, try it, commit `xepress.ref`, and release a new version of xe-journal. A journal
that updates keeps its data: the new version rebuilds its screens on the first start (`XEPRESS_SOURCE` = the
build's hash) and applies any new database patches.

## Tests

```bash
php tests/run.php
```

They prepare nothing themselves: run `bin/prepare.sh` first. They start the app the way phpxe-desktop does (its
router, a per-run token, the manifest's env, a temporary data folder) and check the first start (the journal
theme, the notebooks, the welcome entry, the owner signed in), the window links, the lock, and a packed copy
(`app.phar`, as the release builds it). `PHPXE_DESKTOP_REPO` = a phpxe-desktop checkout (default `../phpxe-desktop`).

## Releases

`bin/release.sh` (or the release workflow on a pushed tag `v<version>`, which signs with the repository secret
`PHPXE_SIGNING_KEY`) builds `dist/xe-journal-<version>-linux-<arch>` + `.sha256` + `.sig`. Bump `version` in
phpxe-desktop.json first.

## Licence

MIT, like xepress.
