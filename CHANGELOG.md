# Release Notes for Block Peek

## 1.1.0 - 2026-12-17

### Added
- Live uploads volume: with project files storage, images uploaded on staging and live go to an asset volume and are used instead of the project image. **Use project image** brings the project image back.
- Paste to upload: paste a screenshot (⌘V / Ctrl+V) while a preview is open, or while pointing at a card in Utilities → Block Peek.
- Cards show the Matrix fields (name and handle) each block type is used in, with a Matrix field filter; the preview says which field it's in.

### Changed
- Preview images keep their own proportions in the utility instead of being cropped.
- “Field-specific images” is now “Images for one Matrix field”, with clearer wording.
- Preview images are only served to people who can access the control panel.
- The project folder setting accepts environment variables as well as aliases.
- Control panel handlers are registered once Craft has finished initialising.
- Problems people can fix (wrong file type, unknown block type) are reported as user errors.

### Fixed
- An empty warning icon showed under every setting.

## 1.0.0 - 2026-12-15

### Added
- Hover previews for block types in Matrix fields’ “New entry” menus, in every view mode.
- Eye buttons on blocks (blocks view) and cards (cards view): hover to see the preview, click to keep it open.
- Upload, replace and remove preview images straight from a block.
- Utilities → Block Peek: every block type as a card with its preview, description and status; search, filters, drag-and-drop upload; a guide to adding images; field-specific and unused images.
- Block descriptions: the entry type’s description shows under the preview, and can be edited in Utilities → Block Peek.
- Field-specific images, which win over the block type’s image in that field.
- Two places to keep images: project files (committed to Git, the default) or an asset volume (uploadable on any environment).
- Uploads are checked, scaled down to the maximum width, and saved as WebP.
- “Manage preview images” user permission.
- Settings page, overridable in `config/block-peek.php`.
- `craft block-peek/status` command, with `--json` and `--strict`.
