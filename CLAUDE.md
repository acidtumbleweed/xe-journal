# xe-journal: notes for Claude

A phpxe-desktop app: xepress in desktop mode as a private journal for the person signed in to the computer. This repo
holds only xe-journal's own parts; xepress is pinned by `xepress.ref` and laid out in the gitignored `app/` by
bin/prepare.sh. README.md has the map.

- **Never copy xepress code here.** A change xepress needs (desktop mode, windows, anything packed apps trip on) goes
  into xepress (acidtumbleweed/xepress: `Desktop\Desktop`, `DesktopController`, public/assets/windows.js, its
  CLAUDE.md), is pushed there, and comes here by moving `xepress.ref` (`bin/update-xepress <tag|commit>`). Same for
  the phpxe compiler (acidtumbleweed/phpxe, reached through xepress's composer.lock).
- Own parts: phpxe-desktop.json (manifest; env turns desktop mode on and names the theme `journal` and content pack
  `journal` for the first start), icon.png, themes/journal (xepress theme format: themes/default/README.md in xepress;
  components used as `<theme-name>`; settings through `Fields`), content/journal (xepress content format:
  docs/CONTENT.md; the welcome entry is a guide to the app: keep it in step with what the app does).
- **Windows**: links with `data-window="<name>"` open a window of their own (xepress windows.js); names used here:
  `new-entry`, `edit-article-<id>`, `read-<slug>`. Theme components keep those attributes.
- **Packed**: releases are `build.protect` "pack" (xe-market's official list installs packed apps only): the code runs
  from `phar://…/app.phar`, where `glob()`/`realpath()` don't work and nothing may be written. xepress goes through
  `Xepress\Support\Files::Glob/Real`; data goes to `{data}` via XEPRESS_STORAGE/UPLOADS/BUILD. The tests run a packed copy:
  keep that green.
- Shell scripts (bin/*) stay shellcheck-clean.
- Tests (must stay green): `bin/prepare.sh` then `php tests/run.php` (needs a phpxe-desktop checkout for its router:
  `PHPXE_DESKTOP_REPO`, default ../phpxe-desktop). Screenshots: owner name "Sam Writer" (XEPRESS_DESKTOP_OWNER),
  never a real account name.
- Releases: bump `version` in phpxe-desktop.json, tag `v<version>`; the workflow runs bin/release.sh and signs. The
  user pushes tags.
