<p align="center"><img src="https://raw.githubusercontent.com/SimpleIM/Block-Peek/main/src/icon.svg" width="100" height="100" alt="Block Peek icon"></p>
<h1 align="center">Block Peek for Craft CMS</h1>

Block Peek is a Craft CMS 5 plugin that shows editors what each Matrix block looks like before they add it. Hover a block type in the “New entry” menu, or the eye button on a block, and see a picture of it and a short note on when to use it.

<p align="center"><img src="screenshots/utility.jpg" alt="Utilities → Block Peek: every block type with its preview" width="800"></p>

## Features

- **Hover a block type** in a Matrix field’s “New entry” menu to see a preview of it.
- **Hover the eye button** on a block to see its preview, or click it to keep it open.
- **Upload images straight from a block.** Blocks without a preview show a faded eye button to people who can manage images: click it and pick a file.
- **Describe each block**: the preview shows the block type’s description, so editors know when to use it.
- **Manage everything in one place**: Utilities → Block Peek shows every block type as a card with its image, description and status, with search, filters and drag-and-drop upload.
- **Optional: create the images from Figma automatically** with Claude Code.
- **Keep images in Git, and still upload on live.** Project files deploy with the site; an optional live uploads volume lets editors add or replace images on staging and live.
- **Paste to upload.** Screenshot a block, point at it, press ⌘V (Ctrl+V).

<p align="center"><img src="screenshots/preview.jpg" alt="The preview of a Call To Action block, opened from the eye button on the block" width="800"></p>

### What it covers

- **Every Matrix field on the site**, and **every block type** (entry type) in them, including Matrix fields nested inside blocks. You don't set it up per field or per block.
- **One image per block type**, used in every field that has that block type. Give one field its own image only when the block looks different there.
- **All Matrix view modes**: blocks and cards views get eye buttons, and every view gets previews in the “New entry” menu.
- **Not covered:** other fields (text, assets, CKEditor and the entries inside CKEditor), and Neo or Super Table.

Requires Craft CMS 5.8+ and PHP 8.2+.

## Install

Block Peek isn't on Packagist yet, so add this GitHub repository to your project's `composer.json`:

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/SimpleIM/Block-Peek"}
]
```

Then install it:

```bash
composer require simple/craft-block-peek
php craft plugin/install block-peek
```

(With DDEV, put `ddev` in front: `ddev composer …`, `ddev craft …`.)

Commit `composer.json`, `composer.lock` and `config/project/`.

## Add the images

Pick whichever suits the project. They all save to the same place.

### From a block

1. Open any entry with a Matrix field.
2. Blocks without a preview show a faded eye button. Click it and choose an image.

On a block that has a preview, click the eye button to keep the preview open, then use **Replace** or **Remove**.

**Paste instead of choosing a file:** take a screenshot (on a Mac, ⌘⇧⌃4 copies it), open the preview, and press ⌘V (Ctrl+V on Windows). Pasting works while a preview is showing, from an eye button or a “New entry” menu item. It's ignored while you're typing in a field, so pasting text into a block still works as normal.

### From Utilities → Block Peek

Shows every block type as a card: its preview, description, image file name, and the fields that use it. Search, or filter to the ones that are missing a preview. Upload by clicking **Upload**, by dragging an image onto a card, or by pointing at a card and pasting an image (⌘V / Ctrl+V). You can also give one field its own image for a block type.

### From Figma, with Claude Code (optional)

This needs [Claude Code](https://claude.com/claude-code) with the Figma connector and a `/block-preview` skill. If you don't use Claude Code, any of the other ways works just as well.

Best for new builds, when the blocks are designed in Figma. In Claude Code, in the project folder, run:

```
/block-preview https://www.figma.com/design/…?node-id=…
```

Link to the Figma frame or page that holds the content blocks. It does every block type that's missing an image in one go. To do only some, name their handles after the link:

```
/block-preview https://www.figma.com/design/…?node-id=… heading video
```

Then Claude:

1. **Checks what's needed.** Runs `craft block-peek/status --json` to list every block type, its handle, and whether it has an image. It installs Block Peek first if the project doesn't have it.
2. **Matches blocks to the design.** Reads the Figma file and pairs each block type with its component (for example `pull-quote` → `blockquote`). If a name isn't an obvious match, it asks you.
3. **Takes the screenshots.** Uses the Figma connection to screenshot each component. Blocks only drawn on full page designs are cropped from the page.
4. **Shows you the crops.** Puts them on one contact sheet for you to check, and fixes any that cut off a block or include its neighbour.
5. **Saves them.** Converts them to WebP at 960 px wide and saves them in `config/block-peek/` as `{handle}.webp`.
6. **Checks them.** Runs `block-peek/status` again, and opens an entry in Chrome to check the previews.
7. **Commits** them on a branch, if you ask it to.

You need Claude Code with the Figma connector signed in, and access to the Figma file. Nothing is uploaded anywhere: the images are files in the project, so you review them in the PR like any other change.

### By hand

Export each block from Figma (or screenshot it on the live site), name it after the block type's handle, and upload it, or put it in `config/block-peek/`:

```
config/block-peek/
├── heroBanner.webp            used by every Matrix field with the heroBanner block type
├── callToAction.webp
└── contentBlocks/
    └── heroBanner.webp        only for the contentBlocks field (wins over heroBanner.webp)
```

Each block type's handle is shown on its card in Utilities → Block Peek. WebP, PNG and JPEG all work. If a block type has more than one, the order is WebP, then PNG, then JPEG.

### Image size

Previews show at up to 464 px wide, so 960 px wide images stay sharp on retina screens. Uploads wider than that are scaled down and saved as WebP. A block is usually 20 to 60 KB.

## Block descriptions

Under the image, the preview shows the block type's **description**: a sentence or two on when to use it, such as "A full-width image with a heading. Use once, at the top of a page."

Descriptions are Craft's own entry type descriptions (Craft 5.8+), so editors also see them in Craft's entry type chips. They're saved in project config and deploy with the site. Add or edit them:

- in **Utilities → Block Peek**: **Add description** on a block type's card, or
- in **Settings → Entry Types**, on the entry type.

Both need admin changes to be allowed (locally). Markdown links and bold work. A block type with a description but no image still gets a preview, with just the text.

## Where images are kept

Choose in **Settings → Plugins → Block Peek**:

| Storage | Where | Uploading | Best for |
|---|---|---|---|
| **Project files** (default) | `config/block-peek/` in the project | Where admin changes are allowed (locally). Commit the images and deploy. | Sites built from a design: images are reviewed in pull requests and deploy everywhere. |
| **Project files + live uploads volume** (recommended) | `config/block-peek/`, plus a folder in an asset volume | Locally to the project files; on staging and live to the volume | Most sites: the design's images deploy everywhere, and editors can still fix one on live. |
| **Asset volume** | A folder in an asset volume | Any environment, including live | Sites where every image is managed on live. |

With project files alone, uploading is turned off where `allowAdminChanges` is off (staging and live), just like project config. The utility explains why.

### Live uploads volume

Choose a **Live uploads volume** under Project files in the settings. Then:

- **Locally** (admin changes allowed), uploads still go to `config/block-peek/`, ready to commit.
- **On staging and live**, uploads go to the volume (in a `block-peek` folder) and are used instead of the project image for that block type. They're marked **Uploaded here** in the utility.
- **Use project image** removes an uploaded image and brings the project image back. Project images themselves can't be removed on live, only replaced.
- Uploads stay on that environment. To use one everywhere, download it and add it to `config/block-peek/` locally.

With an asset volume, each environment has its own images. Use a volume, or a folder, that editors don’t browse. Images are written straight to the filesystem, so they don’t show up as assets unless the volume is re-indexed.

## Permissions

- **Seeing previews:** everyone who can use the control panel.
- **Uploading, replacing and removing images:** admins, and users or groups with **Block Peek → Manage preview images**.
- **Utilities → Block Peek:** admins, and users or groups with the **Utilities → Block Peek** permission. Without “Manage preview images”, it’s read-only.

## Settings

Change them in **Settings → Plugins → Block Peek**, or override them per project in `config/block-peek.php`:

```php
<?php

return [
    // Turn previews off without uninstalling
    'enabled' => true,

    // 'files' (project folder) or 'volume' (asset volume)
    'storage' => 'files',

    // For 'files' storage
    'imagesPath' => '@config/block-peek',

    // For 'files' storage: where uploads on staging and live go (leave null to only upload locally)
    'liveVolume' => 'images',
    'liveVolumePath' => 'block-peek',

    // For 'volume' storage
    'volume' => 'images',
    'volumePath' => 'block-peek',

    // Uploads wider than this are scaled down
    'maxImageWidth' => 960,
];
```

Like any Craft config file, it can vary by environment:

```php
use craft\helpers\App;

return [
    'enabled' => App::parseBooleanEnv('$BLOCK_PEEK_ENABLED') ?? true,
];
```

## Command line

```bash
php craft block-peek/status            # every block type and its image
php craft block-peek/status --json     # the same, for scripts
php craft block-peek/status --strict   # fails if any block type has no image (for CI)
```

## How it works

- On control panel pages, for signed-in users only, the plugin works out which image each block type uses in each Matrix field and passes that to a small script. The browser only asks for images that exist. Nothing is added to the front end.
- Images are served by the plugin to signed-in users. Their URLs change when an image does, so nobody sees an old one and there are no caches to clear.
- Descriptions are Markdown, turned into HTML and cleaned (HTML Purifier) on the server.
- The script adds eye buttons to blocks (blocks view) and cards (cards view), and hover previews to “New entry” menus, including blocks added later and those in slideouts.
- With asset volume storage, the list of images is cached until an image is uploaded or removed in the control panel.

## Development

```bash
composer install
composer check-cs     # Craft coding standards
composer phpstan      # static analysis
```

To try changes in a project, add a Composer path repository pointing at your clone:

```json
"repositories": [
    {"type": "path", "url": "../Block-Peek", "options": {"symlink": true}}
]
```

## Support

Found a bug or have an idea? [Create a GitHub issue](https://github.com/SimpleIM/Block-Peek/issues). For security problems, see [SECURITY.md](SECURITY.md).

## License

Block Peek is free and open source, under the [MIT license](LICENSE.md).

<h2></h2>

Made by [Simple](https://simple.com.au).
