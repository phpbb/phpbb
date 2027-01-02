---
name: Neptune
description: The default style for phpBB 4.0; a tidy, readable forum built on Tailwind.
colors:
  brand-50: "hsl(210 66.7% 96.5%)"
  brand-100: "hsl(208.7 65.7% 93.1%)"
  brand-200: "hsl(208.8 68.6% 86.3%)"
  brand-300: "hsl(208.6 71.2% 76.9%)"
  brand-400: "hsl(208.5 70.2% 67.1%)"
  brand-500: "hsl(210.9 58.1% 54.1%)"
  brand-600: "hsl(211.8 56% 45.5%)"
  brand-700: "hsl(212 60% 36%)"
  brand-800: "hsl(213.2 60.3% 27.6%)"
  brand-900: "hsl(213 61% 21%)"
  brand-950: "hsl(214.1 64.9% 11.2%)"
  page: "#f8fafc"
  page-dark: "#020617"
  card: "#ffffff"
  card-dark: "#0f172a"
  field: "#f1f5f9"
  field-dark: "#1e293b"
  hairline: "#e2e8f0"
  hairline-dark: "#1e293b"
  ink: "#1e293b"
  ink-dark: "#f1f5f9"
  ink-body: "#334155"
  ink-body-dark: "#e2e8f0"
  ink-soft: "#475569"
  ink-muted: "#64748b"
  ink-muted-dark: "#94a3b8"
  unread-sky: "#0284c7"
  notice-amber: "#b45309"
  danger-red: "#dc2626"
  announce-purple: "#9333ea"
  online-emerald: "#047857"
  hot-orange: "#ea580c"
  tint-rose: "#f43f5e"
typography:
  headline:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 900
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  panel-title:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 900
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 700
    lineHeight: 1.375
  body:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.625
  ui:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.43
  label:
    fontFamily: "'Open Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "0.6875rem"
    fontWeight: 700
    letterSpacing: "0.05em"
  emoji:
    fontFamily: "'Apple Color Emoji', 'Segoe UI Emoji', 'Noto Color Emoji', 'Twemoji Mozilla', sans-serif"
    fontSize: "1.5rem"
    lineHeight: 1
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  xl: "12px"
  2xl: "16px"
  full: "9999px"
spacing:
  xs: "0.5rem"
  sm: "0.75rem"
  md: "1rem"
  lg: "1.5rem"
  xl: "2rem"
components:
  button-primary:
    backgroundColor: "{colors.brand-600}"
    textColor: "{colors.card}"
    rounded: "{rounded.lg}"
    padding: "8px 16px"
    height: "40px"
  button-primary-hover:
    backgroundColor: "{colors.brand-700}"
  button-secondary:
    backgroundColor: "{colors.card}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "0 16px"
    height: "40px"
  button-secondary-hover:
    backgroundColor: "#f8fafc"
  input:
    backgroundColor: "{colors.field}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "0 12px"
    height: "40px"
  input-focus:
    backgroundColor: "{colors.card}"
  chip:
    backgroundColor: "{colors.card}"
    textColor: "{colors.ink-soft}"
    rounded: "{rounded.full}"
    padding: "0 12px"
    height: "32px"
  chip-checked:
    backgroundColor: "{colors.brand-50}"
    textColor: "{colors.brand-800}"
  card:
    backgroundColor: "{colors.card}"
    textColor: "{colors.ink}"
    rounded: "{rounded.xl}"
    padding: "24px"
  nav-item-active:
    backgroundColor: "{colors.brand-600}"
    textColor: "{colors.card}"
    rounded: "{rounded.lg}"
    padding: "6px 12px"
---

# Design System: Neptune

## Overview

**Creative North Star: "The Well-Kept Commons"**

Neptune is a tidy shared room. White cards sit on a pale slate page, rows are orderly, and the people and their words stand in front of the chrome. Nothing shouts: one brand blue marks what is active, unread or actionable, and everything else is slate. The room is the same in the dark theme, with near-black slate in place of white.

Density is moderate. Lists (forums, topics, messages) are compact enough to scan; posts and forms are given room to read and write. Structure comes from cards with hairline borders and from small uppercase labels, not from heavy rules, tables or boxed-in panels.

Neptune must not drift toward three looks: prosilver's glossy gradients, bevels and tiny text; a generic SaaS dashboard that reads as an admin panel instead of a place for conversation; or a social-feed clone built around an endless avatar-first stream.

**Key Characteristics:**
- White cards on a pale slate page; near-black slate in the dark theme.
- One brand blue, re-colourable by a board through the `--brand-*` properties.
- Small uppercase labels carry structure; headings are heavy and tight.
- Hairline borders and a faint shadow, never bevels or gloss.
- Light and dark themes and both text directions are equal citizens.

## Colors

A slate neutral scale carries almost everything; a single blue ramp carries the brand. Neptune Blue is the name of the default ramp; a board that redefines `--brand-*` replaces it, and every role below follows.

### Primary
- **Neptune Blue** (brand-600): primary buttons, the selected navigation item, unread-count badges, links on light surfaces, the right-hand end of the category bar. A primary button's hover moves one step *darker*, to brand-700 (7.2:1 with white), as the danger button does; one step lighter (brand-500) drops white text to 3.7:1. Brand text links may shift one step lighter on hover (brand-600 → brand-500 in light, brand-400 → brand-300 in dark) and stop there: that changes the text colour, not a fill behind white text. It is the one recorded exception to the Mirror Pair Rule's 4.5:1 (brand-500 is 3.7:1 on white, but only while the pointer is on the link; the resting colour is 5.1:1; marc, 2026-10-17).
- **Neptune Blue, bright** (brand-500): focus borders and halos, the unread post dot and the line of the unread divider, the right-hand end of the hero band. In the dark theme it takes over the roles brand-600 has in light.
- **Neptune Blue, soft** (brand-400): links and usernames on dark surfaces.
- **Blue tint** (brand-50, brand-100, brand-300): the selected chip, icon tiles and other quiet "this is on" states.
- **Deep blue** (brand-700): the left-hand start of the category bar and hero band gradients, and emphasised text on a blue tint.

### Neutral
- **Page** (page / page-dark): the body background.
- **Card** (card / card-dark): every panel, the sticky header and the footer.
- **Field** (field / field-dark): filled inputs, selects, quiet buttons, the read-forum icon tile.
- **Hairline** (hairline / hairline-dark): card borders and row dividers, and the default border colour, so a bare `border` needs no colour class. In dark the default is `.dark, .dark *` at (0,1,0): any utility or component still overrides it, but a bare element selector in an extension (`td { border-color }`) loses to it.
- **Ink** (ink / ink-dark): headings and primary text.
- **Body ink** (ink-body / ink-body-dark): post text.
- **Muted ink** (ink-muted / ink-muted-dark): metadata, timestamps and labels.

### Tertiary
- **Unread sky** (unread-sky): the unread forum and topic icon tile, on a sky tint.
- **Notice amber** (notice-amber): notices, announcements and warnings, on an amber tint.
- **Danger red** (danger-red): destructive buttons, the notification count dot, reported and disapproved content. Reported rows and post cards use `bg-red-50/60` (`red-950/20` in dark) with muted text stepped up to slate-600 (7.2:1; slate-500 is 4.50:1 on that tint). Moderation markers on them use amber-700, not amber-600 (2.9:1).
- **Announcement purple** (announce-purple): announcement and global-announcement topics, as the topic icon tile and its tag, on a purple tint.
- **Online emerald** (online-emerald): presence and success. The online dot and badge (on posts, private messages and profiles), the index statistics icon, and confirmations such as a submitted vote or enabled push notifications, on an emerald tint. A poll is not a status: its tag is brand.
- **Hot orange** (hot-orange): hot topics, as the topic icon tile on an orange tint.
- **Rose tint** (tint-rose): one of the five letter-avatar tints, and the birthday icon on the board index. Decorative, not a status.
- **Search highlight** (`.posthilit`): the one use of amber that isn't a notice. Searched words in results and in a topic opened from them (`?hilit=`) get a soft amber marker (amber-200/80 under slate-900 text in light, amber-400/25 under amber-100 in dark): a highlighter pen, which a brand tint would not read as. A text mark only, never a tile, tag or fill.

**Group colours.** Usernames and group names keep the colour a board admin gave their group. Light shows it as set. In dark, `theme.js` raises the OKLCH lightness of any colour below 4.5:1 against slate-800 just far enough to reach it, keeping hue and saturation (admin red #AA0000 becomes #F55C4C); names inserted later by script are adjusted too. Usernames are semibold but 14px, which WCAG still counts as normal text.

Core prints some names with an inline colour, and the lift only finds them through a hook. Every print site needs its hook:

| Core output | Printed in | Hook |
|---|---|---|
| `get_username_string()` names | everywhere | `username-coloured` (core adds it) |
| Group names a Neptune template prints with `style="color: …"` | group lists, PM views, MCP | add `group-coloured` to the element |
| Forum moderators (`get_forum_moderators()`) | forum list, viewforum, viewtopic | wrap in `forum-mods` |
| `RECIPIENTS` (`get_recipient_strings()`, group links with no class) | PM folder, MCP front page, MCP PM reports | wrap in `core-coloured` |
| `S_GROUP_OPTIONS` (`ucp_pm_compose.php`, `<option style>`) | PM compose | matched as `#group_list option`. A selected option overrides the lift: `main.css` paints every selected multi-select option brand-600 with white text (brand-400 with slate-900 in dark), `!important` over the inline colour. A pale tint was rejected: 1.1:1 against the list (marc, 2026-10-17) |
| `[color]` BBCode | posts, PMs, previews, signatures, forum rules, forum descriptions | inside `.content`, `.signature`, `.forum-rules` or `.forum-desc` (the last two also get the post styles for links, lists, quotes and code) |

A new core fragment with inline colours gets wrapped in `core-coloured`.

### Named Rules
**The One Blue Rule.** Brand colour is always a `--brand-*` step. No literal hex or other blue stands in for it, so a board that redefines the ramp re-colours the whole style.

**The Rare Gradient Rule.** A gradient is a highlight, used in exactly two places: the category bar and the hero band. Both are flat, two-stop and brand-only (darker at the start edge, mirrored in right-to-left), with no gloss, bevel or sheen. Everything else is a solid fill. Two recorded exceptions, neither a surface: the font-colour button's 4px red–green–blue sample bar, and the 80–96px banner on a member profile (brand-only, mirrored; marc, 2026-10-16).

**The White-on-Blue Rule.** White text sits only on brand-600 or darker, and only at full opacity. brand-500 is 3.7:1 with white and 70% white on it 2.6:1, so a label, badge or count on a blue fill is solid white; a selected item that is itself brand-600 inverts its badge to a white pill with brand-700 text. A blue fill behind white text never steps lighter, not on hover and not at the end of a gradient.

**The Mirror Pair Rule.** Muted text is `ink-muted` on light and `ink-muted-dark` on dark, never the reverse: slate-500 on a dark card is 3.75:1 and slate-400 on white is 2.6:1. All text clears 4.5:1 in both themes, except admin-set group colours (the dark theme lifts them; see Group colours) and the transient hover step of brand text links (see Neptune Blue). Icons that carry meaning on their own use the same pair and so clear the 3:1 non-text minimum; only `aria-hidden` decoration beside a text label may go lighter.

**The Labelled Tile Rule.** Topic and forum status tiles are decorative: the status is always present as text, in a screen-reader-only label and the tile's `title` (for example `TOPIC_FOLDER_IMG_ALT`), so the tile colour supports the meaning rather than carrying it. Tile icons are therefore exempt from the 3:1 non-text rule (WCAG 1.4.11), though they clear it anyway (about 4.4:1 to 4.6:1 on the -100 tints in light; the dark read tile is about 3.1:1). The exemption holds only while the label is there: any new or changed tile keeps its sr-only status text. Icons that are links or controls on their own, such as the unapproved marker, still need 3:1.

**The Real Step Rule.** Only real palette steps exist (50, 100 … 900, 950). An invented step produces no colour at all and the element silently inherits its parent's.

**The 3:1 State Rule.** Anything that shows state or focus without text clears 3:1 against its surface, in both themes: focus rings, a chip's checked border, a switch track, a checkbox outline, an icon-only control. A soft halo (brand-500 at 25%) or a pale border (brand-300, slate-300) is decoration, never the only cue. Focus is the 2px brand-500 ring with a 2px offset (white on the category bar and other blue fills). A state that differs only in colour also gets a shape: the chip's check mark, the switch knob's position.

**The Filled Selection Rule.** The one selected item in a set is a solid brand fill, never a tint: the selected item in the UCP and MCP sidebars, selected options in a multi-select, the current emoji category, the current letter in the member list's "Username begins with" strip, the current page of every pager (the last two with `aria-current="page"`, mini pagers included). Every such fill has a forced-colours twin in `main.css` (Highlight / HighlightText) keyed on the state attribute, so a new pager or strip that sets `aria-current` is covered. A pale tint (brand-50, brand-100, brand-950, brand-500/15) is about 1.1:1 against its surface and fails the 3:1 State Rule, so it is hover or decoration only.

In light the fill is brand-600 with white text (5.1:1). In dark it must still clear 3:1 against its own surface: brand-600 with white passes over slate-900 (3.5:1, the sidebars) but not over slate-800 (2.9:1, a field), so selected options and other compact selections invert to brand-400 with slate-900 text (6.6:1 on slate-800). Brand-500 with white is never used. Hover steps darker (brand-700) in light and lighter (brand-300) on the dark brand-400 fill. A focused fill takes the focus ring with its 2px offset, because a brand ring flush on a brand fill disappears. Toggles that can be on in any number (notification chips, checkboxes) are not selections: they keep an outline plus a mark.

Two recorded alternatives. **Panel tabs** that sit on a hairline directly above the panel they open (the posting Options / Attachments / Poll creation tabs) mark the current tab with a 2px brand underline on that hairline (brand-600, 5.1:1; brand-400 in dark, 7.5:1) and darker text, because a brand fill there would read as a second primary button next to Submit (marc, 2026-10-17). A mode switch with no attached panel (the MCP topic Display / Split / Move tabs) is a segmented track with the fill. The **active row of a suggestion list** (the @mention popup, the live member search) is a keyboard cursor, not a selection: it keeps its tint plus an inset 2px brand-500 ring, like a focused emoji.

## Typography

**Body and Display Font:** Open Sans, bundled with the style, with the system UI font as fallback.
**Code Font:** the system monospace stack.
**Emoji Font:** the platform's colour emoji font. The picker's glyphs (`.c-emoji`, `.c-emoji-foot-glyph`, `.c-emoji-tone`) name Apple Color Emoji, Segoe UI Emoji, Noto Color Emoji and Twemoji Mozilla, so a glyph never falls back to Open Sans; the sans stack in `tailwind.config.js` ends with the same fonts for emoji typed in posts. No emoji font ships with the style. Emoji names (the buttons' `aria-label`) come from `theme/<language>/emoji.json`, next to that language's `stylesheet.css`; `theme/en/emoji.json` is the fallback, and a language without a file costs one failed request when the picker first opens. Where the names are English on a board in another language, `emoji-picker.js` marks each button `lang="en"` (WCAG 3.1.2).

**Character:** One humanist sans for everything, at heavy weights for headings and regular for reading. Hierarchy comes from weight and case, not from a second typeface.

Open Sans ships with the style as local font files (weights 300 to 800, upright and italic), so the page makes no third-party font request. It covers Latin, Cyrillic, Greek, Hebrew and Vietnamese; other scripts, such as Arabic, use the reader's system font. Open Sans's heaviest weight is 800, so the 900 weight below renders at 800.

### Hierarchy
- **Headline** (900, `text-xl` 1.25rem rising to `text-2xl` 1.5rem, tight tracking): the title of a page that is the content: the topic page, posting, search, report and email forms step up at md, the others (forum, search results, FAQ, profile, group, message box, confirm page) at sm. The message box, confirm page and member list use 700, not 900.
- **Panel title** (900, `text-lg` 1.125rem rising to `text-xl` 1.25rem from sm, tight tracking): the heading of a User or Moderator Control Panel page and of the sign-in, registration and password pages. It is the most common page heading (about 48 of the page titles).
- **Title** (700 to 900, 1rem to 1.125rem): post subjects and panel headings. On the forum list the forum name is 700 and the last-post subject under it 600, so the name still outranks the topic title (marc, 2026-11-01; both were 900, which renders as 800).
- **Body** (400, 0.875rem rising to 1rem from md, line-height 1.625): post content.
- **UI** (400 to 600, 0.875rem; 0.75rem for metadata): rows, forms, navigation, timestamps.
- **Label** (700 to 800, 0.625rem to 0.6875rem, uppercase, 0.05em tracking): column headings, section labels, status tags.

**The Rem Rule.** Type is set in rem, never px, so it follows the reader's font-size setting. The label step has a theme token, `text-2xs` (0.6875rem, no line height), used instead of `text-[11px]`; any other off-scale size is a rem arbitrary value (`text-[0.8125rem]`). A grep for `text-\[[0-9.]+px\]` should return nothing. Three off-scale sizes are deliberate: the display-options select caret (0.625rem), code boxes (0.8125rem) and the emoji glyph in the phone picker (1.625rem, so seven columns fit).

### Named Rules
**The Label Rule.** Uppercase is reserved for labels of 0.6875rem (11px) or less with wide tracking. Sentences, headings and buttons are never uppercased, with one incumbent exception: the category name in its blue bar.

## Layout

One centred column, at most 1280px wide, with side padding of 16px on phones, 24px from 640px and 32px from 1024px. The sticky header and the footer span the full width; their content aligns to the same column.

Pages are a vertical stack of cards with 24px between them. Inside a card, padding is 16px on phones and 20px to 24px above. Rows inside a list card are separated by hairlines, not by gaps.

Responsive behaviour is structural, not just scaling:
- A post is two columns from 768px (a 14rem poster column beside the content) and stacks below that, with the poster as a compact strip on top.
- The User Control Panel has a 15rem settings sidebar from 768px; on phones it collapses into a single "Module / Page" disclosure above the content.
- The header search field and quick links live in the bar from 768px and move into a slide-down panel on phones.
- Dialogs are centred cards from 640px and full-width sheets below it. The emoji picker is a popover under its toolbar button, aligned to the button's end edge (above it when there is no room below), from 640px; below that it is a bottom sheet.

The vertical scrollbar gutter is always reserved, so pages do not change width between short and long content. All spacing and positioning is direction-aware (start/end), so the layout mirrors for right-to-left languages.

## Elevation & Depth

Flat with hairlines. Depth is conveyed by surface colour (card on page, field on card) and a 1px border; shadows are faint and structural, never decorative.

### Shadow Vocabulary
- **Resting card** (`box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05)`): cards, panels and primary buttons.
- **Raised on hover** (`box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)`): a post card under the pointer.
- **Floating** (`box-shadow: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1)`): dropdown menus and the page-jump popup. The notification panel is the exception: it is wide, and fixed to the viewport on phones, so it takes the Modal shadow.
- **Modal** (`box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.25)`): the alert box, dialogs and the emoji picker. The alert box, the avatar cropper and the confirm dialog sit over a blurred slate backdrop (3px blur), and the member-search dialog over a 4px one (`backdrop-blur-sm`); the emoji picker has no blur: its backdrop is transparent from sm up and a dimmed (not blurred) page below it.

### Named Rules
**The Hairline First Rule.** A surface is separated by its border and its fill before it gets a shadow. Only things that float above the page (menus, dialogs) get a shadow larger than the resting one.

## Shapes

Soft rectangles on a fixed scale. Cards and popovers have gently curved corners (12px); buttons, fields, icon tiles and navigation items are one step tighter (8px); small tags and tool buttons 4px to 6px; avatars, count badges, chips and status pills are fully round. Dialogs go up to 16px. Borders are 1px hairlines (the colour-swatch input's inner corner is the field's 8px minus the 1px border); nothing on screen has a thick edge or side stripe (only the print view marks quotes with a 3px leading edge).

## Components

### Buttons
Plain and confident: solid fills (the secondary button is white with a hairline), no gradient.
- **Shape:** gently curved (8px), 40px tall (44px on touch screens), bold 14px text, 16px horizontal padding.
- **Primary** (`c-button-primary`): Neptune Blue fill with white text and the resting shadow; hover darkens to brand-700 so the label keeps 4.5:1 (brand-500 left it at 3.7:1). prosilver's `button-form` / `button-form-bold` are styled the same, but only as an alias for templates Neptune doesn't override (fallbacks, extensions); Neptune's templates use `c-button-primary` and keep `button1 button` as hooks.
- **Secondary** (`c-button-secondary`): white with a slate-300 border and ink text (dark: slate-900 with a slate-700 border); hover fills slate-50 (dark: slate-800). Used for Cancel, Reset, side actions on cards and pale strips, filters, Go buttons and Disapprove. It is white, not the slate-100 field fill, because every secondary button sits on white or the slate-50 page, where that fill is 1.05–1.10:1 (marc, 2026-10-17 and 18). The file input's Browse button (`c-file-input`) is drawn the same way. A secondary button that needs a status colour (the quick-mod tools' amber) overrides border, fill and text with utilities.
- **Small** (`c-button-sm`, added to any of the above): 32px tall, 12px text, 12px padding, for buttons inside a panel row (PM Add, list filters, the sort menu, page jump, moderation notices). Still 44px on touch.
- **Wrapping** (`c-button-wrap`, added to any of the above): for a long label. It wraps instead of running off a narrow screen at large text sizes; one-line labels keep the 40px (44px on touch) height.
- **Destructive** (`c-button-danger`): Danger red fill with white text, same shape; hover darkens to red-700 so the label keeps 4.5:1.
- **Destructive outline** (`c-button-danger-outline`): red text and a red hairline on the card fill. Only for the broader action of a destructive pair (Delete all beside Delete marked), and always behind a confirm step: core's confirm page where core has one, otherwise `data-confirm="…"` on the button, which opens the confirm dialog (Cancel focused, the confirm button repeating the action's own label).
- **Text action** (`c-text-action`): a button that reads as a link, in brand text with an underline on hover (Mark all / Unmark all at the foot of lists, separated by an `aria-hidden` bullet). On touch it gets an invisible 44px-tall hit area, so its row (`.display-actions`) keeps a 16px row gap, enough to clear the area's 14px reach.
- **Sort cue** (`data-sort-default` / `data-sort-current`, member list and UCP attachments): the current column's header link is ink with a 10px chevron after it (a `c-sort-chevron` span `theme.js` appends, because `::after` belongs to the link's `c-hit` area), pointing down for descending, and its `<th>` gets `aria-sort`, but only when the link is the column's own (last) link. A second sort link in the cell (the member list's Rank beside Username) gets `aria-current="true"` instead, so a screen reader hears "current" without a direction; accepted, since core has no string for it. `theme.js` takes the state from the server-rendered sort selects, then the URL, then the table's `data-sort-default="key dir"`. In forced colours the chevron is LinkText.
- **Focus:** a 2px brand ring offset from the button by 2px, on keyboard focus only (`focus-visible:ring-*`, never `focus:ring-*`, on links and buttons), so a mouse click shows no ring. Fields are the exception: a text field, select or textarea shows its focus state on click too.
- **Disabled:** 50% opacity, no pointer events.

### Chips
- **Style:** 32px pill with a hairline border, card fill and muted semibold (600) 12px text.
- **State:** checked turns to a blue tint with a brand-600 border (brand-400 in dark), deep blue text and a check mark before the icon, so the state is a shape as well as a colour. Focus shows the 2px brand ring offset by 2px, as on buttons. A chip is a real checkbox with a visible label.

### Cards / Containers
- **Corner Style:** 12px.
- **Background:** card on page.
- **Shadow Strategy:** resting shadow only; see Elevation.
- **Border:** 1px hairline.
- **Internal Padding:** 16px to 24px; list cards have no padding and let rows run edge to edge.
- **Category block:** a list card whose header is a blue bar (brand-700 to brand-600, left to right, mirrored in right-to-left) with a white uppercase title and small white column labels. White is 7.25:1 at the start and 5.08:1 at the end; the bar was brand-600 to brand-500 until the 2026-10-17 audit, where white fell to 3.7:1 and the 70% white labels to 2.6:1.

### Inputs / Fields
- **Style:** filled, 40px tall (44px on touch screens), 8px corners, field fill with no visible border at rest; a slightly darker fill on hover.
- **Text size:** 14px, with a few compact fields at 12px (topic and forum search, display-options selects). On touch every field, select and textarea is at least 16px, because iOS Safari zooms in on focus below that. This is a floor in `main.css` beside the 44px height, so it also covers core and extension markup and wins over a template's `text-xs`/`text-sm`. Never `maximum-scale=1` instead: it blocks pinch zoom (marc, 2026-10-17).
- **Focus:** the fill becomes the card colour, the border turns brand-500 and a 4px soft brand halo appears.
- **Select:** same as a field, with a small drawn caret that flips side in right-to-left.
- **Checkbox:** a drawn 18px rounded box; checked is a brand fill with a white tick, with a dash for the indeterminate state.
- **Checkbox and radio outline:** slate-500 when unchecked in both themes (hover one step darker in light, lighter in dark), to clear the 3:1 non-text contrast. Slate-300 was rejected (marc, 2026-10-13).
- **Radio** (`c-choice`): drawn like the checkbox, an 18px circle; checked is a brand fill with a white dot. Not the native control, which can only be tinted once checked and showed the browser's grey in dark.
- **Disabled:** 40% opacity.
- **Textarea:** grows with its text, as prosilver's `phpbb.resizeTextArea()` does: the message editor up to 500px, others up to 250px, never past the window height less 200px. It only grows, so a size the reader dragged stays unless the text needs more, and an emptied field returns to its template height (the quick reply's collapsed bar). Off under 500px window height and with the class `no-auto-resize`.
- **Live member search** (`data-ajax="member_search"` on the username field in `memberlist_search.html`): an ARIA combobox. From `data-min-length` characters (default 3) a 350ms pause in typing asks `memberlist.php?mode=livesearch` for up to 10 names, shown in the listbox named by `data-results` (row markup from a `<template data-result-template>`). Arrow keys move the active row (the keyboard-cursor look from the Filled Selection Rule), Enter or a click puts the name in the field without submitting, Escape closes the list without also closing a dialog around it, and IME composition is left alone. Answers are cached per keyword; a keyword that only adds letters to one with no results isn't sent; a stale answer never replaces a newer one. Without JavaScript it is a plain text field.

### Navigation
- **Header:** a sticky card-coloured bar with a bottom hairline. It holds the menu, search and the user's controls. While the hero band is in view the bar carries no board name; the name slides in when the band scrolls away.
- **Hero band:** an optional band below the bar stating the board's identity over a brand gradient or a board-supplied image, always with a dark scrim so text stays legible.
- **Settings sidebar (UCP):** module rows with an icon; the selected module expands to its pages, and the selected page is a solid Neptune Blue row with white semibold text.
- **Pagination:** 32px bordered buttons on the card colour; hover adds a brand border. On touch screens (`pointer: coarse`) the gap widens to 12px and each button gets an invisible 44px hit area (`after:-inset-1.5`), so the look holds and the areas never overlap.
- **Breadcrumbs:** muted text with chevrons that follow the reading direction.

### Post
The signature component. A card split into a poster column on a faintly tinted background and a content column. The first unread post is preceded by the unread divider: a 1px brand line either side of an 11px uppercase "Unread posts" label in brand text, which is also the jump target for "View first unread post". Each unread post shows a small brand dot before its number, with "Unread post" for screen readers. Actions sit in the post's top corner as quiet icon buttons; the card lifts slightly on hover.

### Letter avatar
When a member has no avatar, a rounded tile shows their initial on one of five soft tints (rose, amber, violet, emerald, sky), chosen from their id, so a member has the same colour everywhere. Every initial tile comes from `avatar.html` (posts, quick reply, header, notification dropdown, PMs, profiles, lists); `avatar_round` gives the round version and `avatar_alt_empty` hides it from screen readers where the name is beside it. A guest has no id and so no tint: the quick reply draws a neutral slate "U" tile by hand, and the quick reply and header user menu crop an image avatar to a fixed square there, which `avatar.html` (natural size, capped by its container) does not. In the post column a letter tile has no frame, while image avatars get a 2px white (dark: slate-800) border and a small shadow; both are 64px (48px on phones), so poster columns line up.

### Notifications
Read and unread items (UCP list and header dropdown): an unread item has the brand or sky tint, the dot (on the avatar in the list, the mark-read dot in the dropdown), the "Mark read" control and darker text (title slate-800, dark white). A read item is plain, with title and reference one step quieter (slate-600, dark slate-400, both above 6.9:1) and nothing in the Mark column. A grey tick on read rows was dropped: under a "Mark read" heading it looked like a checked box (marc, 2026-10-18). A heavier weight was rejected, since core already bolds the notification type. When the dropdown marks an item read in place, `theme.js` swaps the text from the element's `data-ink-unread` classes to its `data-ink-read` classes.

## Do's and Don'ts

### Do:
- **Do** keep gradients rare and flat: a two-stop brand gradient highlights the category bar and the hero band, nothing else.
- **Do** take brand colour from the `--brand-*` ramp only, and neutrals from slate.
- **Do** build pages from cards (12px corners, hairline border, resting shadow) on the page colour.
- **Do** keep every control 40px tall so buttons, fields and selects line up in a row. On touch screens (`pointer: coarse`) they all grow to 44px together, so the row still lines up. The button components carry that step themselves; a `main.css` base rule does it for every text-like `<input>` and `<select>`.
- **Do** build every text button from a component class: `c-button-primary`, `c-button-secondary`, `c-button-danger` or `c-button-danger-outline`, plus `c-button-sm` for the 32px size. Don't hand-style a button with `bg-brand-600 px-4 py-2 …`: copies drift (they had settled on 32, 36 and 40px with three text sizes) and miss the touch step. A special colour (the amber Quick-mod tools) is a component class plus colour utilities, which override it.
- **Do** give every tap target 44px on touch. A control that carries a size has the step in its component: buttons, fields, `c-chip`, `c-tool-button`, the emoji tabs and tone button; `c-check` is a 44px input with a transparent 13px border (and -13px margin) around the same 18px box, since list mark boxes have no label to tap; a label around a `c-check` or `c-choice` gets `min-height` and `min-width` 44px from `main.css`. Anything smaller keeps its look and grows an invisible hit area: `c-hit` (a 44px-tall link area) or `relative after:absolute after:-inset-*`, limited to `[@media(pointer:coarse)]` wherever neighbours sit closer than the inset, with the gap widened to match. An icon-only link adds `[@media(pointer:coarse)]:after:-inset-x-3` for 44px width (a 20px icon; `-inset-x-3.5` for 16px, `-inset-x-4` for 12–14px), plus `[@media(pointer:coarse)]:ms-3` when a username sits just before it. A wrapper whose links core writes as HTML takes `c-hit-links` (message pages, the MCP return-link line, log details, the editor's `BBCODE_STATUS`); `main.css` covers the quote header's arrow (`a[data-quoted-post]`, `a[data-msg-id]`).
- **Do** grow the row itself, not an area, where rows sit flush: list rows (sidebar items, dropdown and menu items, the forum jump) take `[@media(pointer:coarse)]:py-3`, so a 14px row with its 20px line is 44px (rows in `text-base` with `py-2.5`, the phone menu, already are). Stacked lists of plain links (the footer, the FAQ index) make each link a `block` with coarse `py-3` and drop the list's `space-y` on touch. A full-width notice that is a link (the MCP post notices) takes `[@media(pointer:coarse)]:py-3.5`. An icon-only control inside a field is `[@media(pointer:coarse)]:w-11` with the input at `ps-12` / `pe-12` (header, search-within, topic and forum search); icon markers in list rows (reported, unapproved) are a 24px box with a `-inset-2.5` area.
- **Do** keep a field and its button together on one line. The field gets `min-w-0 flex-1 basis-40` plus a cap (`max-w-xs`, or a preferred `sm:` width that can still shrink: `sm:grow-0 sm:basis-64`) instead of `w-full`, and the button `shrink-0`; a `w-full` field takes the whole line and pushes its button below (MCP post details, Warnings, MCP forum and topic actions, PM folder name). Where a visible label sits in front, field and button go in a non-wrapping `flex min-w-0` group, so they wrap together after the label (groups membership, PM export). Find sites by measuring a row's button against its field at 375, 640, 1040 and 1440px, not from a list.
- **Do** keep `c-hit` areas clear of each other and of fields. A `c-hit` area reaches 14px up and down and, being positioned, paints over a field above it, so a tap on the field's bottom edge would follow the link. Where a link follows a field or button (Find a member under a username box), the gap grows on touch: `[@media(pointer:coarse)]:space-y-3.5` on the wrapper or `:mt-3.5` on the link (`!` to beat a `space-y-*`; a link inside an inline element such as `<strong>` needs that element to be a `block`). In a wrapping flex row use `:gap-y-3.5`; under a heading or title link (subforums under a forum title) `:mt-3.5`; table rows that each hold a `c-hit` link (MCP other users and IPs) take `:py-3.5` on the cells. Next to a control with its own 6px area (pagination, Jump to page, Display options: `after:-inset-1.5`) the gap has to hold both: `:gap-y-5` in a wrapping row (PM inbox pagination, viewforum's and viewtopic's top and bottom rows, the search results bar). Side by side, two `c-hit` links need about 8px; closer than that (an IP and its "(Look up IP)"), the second drops its start-side reach with `:after:start-0`. Breadcrumbs take `c-hit` plus `:after:-inset-x-2`, so a short crumb such as "Main" is 44px wide (the bar's 14px padding holds the area), and a wrapped trail gets `:gap-y-7`. Usernames in a wrapping recipients list, and links inline in a meta line (the PM folder name, a last-post time), are row content and take no `c-hit`. Find new sites by grepping for `c-hit` before or after an `input`, `select`, `textarea`, `button` or other `c-hit` link, and for `flex-wrap` rows that hold `pagination.html` or Display options; not from an audit's list.
- **Exception:** the emoji picker's ten category tabs on a phone are about 32px wide (44px tall). On a touch tablet (coarse pointer, 640px and up) the card widens to 31rem, so tabs are about 45px wide and cells 59px. The drag handle is a 24px strip. Ten 44px tabs need 458px and a scrolling strip would hide the last three categories, so all ten stay visible: 32px is above the 24px WCAG AA minimum, and a mis-tap only switches category. Below 640px the grid has 7 columns, so every cell is 49px.
- **Exception:** text links that are the content of a list row keep their text height on touch: forum and topic titles, the last-post subject, post subjects, and usernames in "by …" lines, moderator lists and post headers (19–27px tall). Growing them to 44px made the forum list 56% taller and the topic list 35% taller at 375px (marc, 2026-10-18); an invisible area would need about 28px of extra spacing between lines 4–8px apart. On a phone they do not meet WCAG 2.5.8 (24px): a known AA gap, accepted (audit P2-2, 2026-10-25), while the row's other targets (status tile, last-post arrow, buttons) stay 44px. On a mouse they do: under `pointer: fine`, `main.css` gives `a.topictitle`, `a.username`, `a.username-coloured`, `.c-hit` and `.c-hit-fine` a 5px area above and below (`.c-hit` and `.c-hit-fine` also 2px each side, for links under 24px wide; not on names and titles, where Firefox then ends a name that just fits in a truncating line with an ellipsis). A `truncate` parent clips that area, so it gets `md:-my-1.5 md:py-1.5` (the forum list's last-post line); verify with `elementFromPoint`, since axe cannot see `::after`. A text link that needs no touch area takes `c-hit-fine`. The 44px rule still holds for every button, icon control and standalone small link.
- **Don't** put `c-hit` on a link that has `truncate`: its `overflow: hidden` clips the area. Move `truncate` to an inner `<span class="block truncate">` and give the link `min-w-0`. An icon link in a line of truncated text (the forum list's last-post arrow) makes the line a flex row, with `truncate` on the text's own `min-w-0` span and `shrink-0` on the link. A focus ring is clipped the same way, so a link that is the whole content of a truncating span (the poster name) gets `-m-1 p-1` on that span (the ring is a 2px outline at a 2px offset).
- **Do** check text contrast at 4.5:1 in both themes, using the muted pair the right way round.
- **Do** make a link inside muted text look like a link without colour: brand text, semibold and an underline (`underline-offset-2`), as in the editor's BBCode status (`[&_a]:` on its wrapper), draft topic links, the topic review's time link, and links core writes into message pages, FAQ answers and alerts. Brand on slate-500 is about 1.1:1, so colour alone fails WCAG 1.4.1.
- **Do** let `main.css` style usernames: core's `a.username` and `a.username-coloured` are semibold everywhere, colourless names are brand-600 (brand-400 in dark), and every name underlines on hover (marc, 2026-10-18; fifteenth audit P2-1). Templates add nothing to the name itself. Where a name is the title of its row or header (the poster column, PM author, member list, team, who-is-online and MCP user rows, PM compose recipient chips), the wrapper gets `c-username-title` and the name keeps the wrapper's ink and weight, like a topic title. A metadata line around a name stays normal weight, so the semibold name stands out.
- **Do** build a server-rendered error box as `<div role="alert" class="c-error-box">` with the `triangle-exclamation` icon and its text in a `<span>` (the report form is the model); the class carries the red-50 / red-200 look, `scroll-mt-24` for the sticky header and `focus:outline-none`. `theme.js` focuses the first `.c-error-box` once on load, only when nothing else has focus, because `role="alert"` on content present at load is not reliably announced. A notice that is on the page every visit takes `data-no-focus`. Where a field has `autofocus` (login, password reset) the field keeps focus: give the box an `id` and the field `aria-invalid="true"` and `aria-describedby` pointing at it. Never repeat the utility string; use the class.
- **Do** give `default-submit-action` to posting forms only (posting, PM compose, quick reply): `theme.js` then swallows plain Enter in every field, so a stray Enter doesn't post or save a draft. Every other form (registration, login, UCP) keeps native Enter in text fields, with the intended submit first in the DOM, or `data-enter-click="selector"` on a field with its own button, or `data-enter-none` on a field with none that sits in a form whose first or shared button would do something else (the MCP merge topic ID). Where such a form has several submit buttons, `theme.js` also swallows Enter in checkbox, radio and range fields (the cropper's zoom slider, the notification chips); the confirm page's hidden first "Yes" (`invisible`, `data-default-submit` on its wrapper) marks the intended default and is left alone. That copy must not be `inert`: Firefox then treats the default button as unusable and Enter submits nothing (Firefox 132). The sticky header is cleared by `scroll-padding-top` on `html` (5rem). While an attachment upload or delete runs, `attachments.js` holds the form's submit and sends it again with the same button once the queue is empty.
- **Do** tie a profile field to its explain text and error without touching core's input (core prints it as a ready-made string): the explain `<span>` and the error box get an `id` and `data-describes="field id"`, a required field's `<label for>` gets `data-required`, and `theme.js` sets `aria-describedby`, `aria-invalid` and `aria-required` on the input. The question-and-answer CAPTCHA sets `aria-required` and `aria-describedby="answer-explain"` directly, since its input is Neptune's own markup.
- **Do** guard an AJAX action against a second keyboard activation: poll voting, mark-as-read and every `data-ajax` link return early while `#loading_indicator` (their scrim) is up, because the scrim blocks the pointer, not Enter.
- **Do** let a reader stop a time limit on an alert (WCAG 2.2.1). Self-closing confirmations ("Forums have been marked read", 3 seconds, countdown bar) are `phpbb.alert()` followed by `phpbb.closeDarkenWrapper(delay)`; that function owns the behaviour, so a new one calls it and adds no timer. While the pointer is over the box the clock waits and restarts from the full delay when it leaves. Once the reader engages (click, tap, key press, focus on its close button or a link) it stays until closed; the focus the box takes on opening doesn't count. An alert that carries a choice, a link or an error doesn't auto-close (the poll error).
- **Do** keep keyboard focus when an action disables or hides the control that was pressed. A busy row marks the focused button `aria-disabled` (styled like `disabled` on every `c-button-*`) and ignores clicks while `aria-busy`, since a disabled focused button sends focus to `<body>` (attachment delete, the cropper's Save). A button that hides itself moves focus to the control it changed and `announce()`s the result (timezone suggestion, web push), unless focus landing there already says it. Where core's own script disables or hides the button (web-push test, "Subscribe again"), `keepFocus(control, fallbacks)` in `theme.js` parks focus on the next usable control or the fieldset and returns it when the button is back.
- **Do** make a height-limited scroll box keyboard-scrollable only while it scrolls: `tabindex="0" data-scroll-focus` (MCP post details, the warn page's post). `theme.js` drops the tabindex while the content fits, so a short post is no empty Tab stop; without JavaScript it stays focusable.
- **Do** build spoken and visible punctuation from core's strings: `lang('COLON')` and `lang('COMMA_SEPARATOR')` in templates, a `COLON` / `data-l-colon` string passed to scripts, never a literal `:` or `, `; and no brackets around a count ("Search results: 12", not "(12)"). Pointing glyphs turn with the reading direction and are not read aloud: the "author » time" separator is `<span aria-hidden="true" class="inline-block rtl:-scale-x-100">&raquo;</span>`; "|" and "/" between parts are `aria-hidden` too. A control that repeats on every row (Select, Link) takes its subject through `aria-labelledby` (its own id plus the row's name element). Brackets around a *value* annotation (a file size, an age, an IP, "(Inactive)") stay.
- **Do** use start/end spacing and direction-aware icons so the layout mirrors in right-to-left: the `S_CONTENT_FLOW_BEGIN/END` icon names where core offers them, `rtl:rotate-180` for a plain arrow, and `rtl:-scale-x-100` (a mirror, so the shape stays upright) for icons with no flow variant: Login (`right-to-bracket`), Reply and Forward (`reply`, `share`). Rotation icons (the cropper's rotate left/right) and the history clock stay as they are.
- **Do** treat `:has()` as an enhancement (PRODUCT.md, browser support). A state that a `has-[…]` utility draws also gets a `data-has-checked`, `data-has-focus` or `data-filled` attribute from the end of `theme.js` where `:has()` is missing, and the utility's twin selects on it. The one state with no stand-in is the touch-size label in `main.css` (`label:has(> .c-check, > .c-choice)`): on Firefox before 121 and Safari 15.4 the label keeps its normal height.
- **Do** respect `prefers-reduced-motion`: state changes become instant, with no slide or scale.
- **Do** cap every popup or menu panel that can be taller than a short screen (landscape phone, 200% zoom): `max-h-[calc(100vh-N)] supports-[height:100dvh]:max-h-[calc(100dvh-N)] overflow-y-auto overscroll-contain` (`vh` first as the fallback for browsers before Safari 15.4 and Chrome 108). N is the sticky header's 4rem plus the panel's offset below it: 4rem for the phone menu, 5rem for panels under a header or toolbar button (user menu, quick links, topic tools, quick-mod, sort options), 5.5rem for the notification panel (fixed at 4.5rem from the top). A panel taller than the viewport can't be scrolled into view behind a sticky header (WCAG 1.4.10). In a column panel only the list scrolls, so its header and footer links stay visible. A panel that opens from a button in a start-aligned row (topic tools, quick-mod, sort options) also carries `data-dropdown-clamp`, so `theme.js` keeps it 8px inside the viewport below lg.
- **Do** size the scrolling body of a dialog that has no fixed height with `flex-auto` (`flex: 1 1 auto`), not `flex-1`: a dialog is a flex column with a `max-height`, and with a zero basis and auto height WebKit collapses the body to a sliver on desktop (the cropper stage showed 40px of 448px). `flex-auto` fills the fixed-height phone sheet the same way and scrolls inside the body on a short window.
- **Do** give the cropper's handles a system colour in forced colours (`.c-avatar-cropper .cropper-point` is `CanvasText`): forced colours swap the brand fill for Canvas, leaving the handles as faint squares. WebKit reports the query but changes no colours, and Safari has no forced-colours mode.
- **Do** give a link that becomes a dialog only where `<dialog>` exists (Find a member, More smilies: `target="_blank" rel="opener"`) a popup-window fallback, as prosilver had. Before Firefox 98 `theme.js` calls `openPopupWindow()`, a `window.open` popup with prosilver's features (760 × 570 as `_usersearch`, 750 × 350 as `_phpbbsmilies`). A blocked popup, a modifier-key click and the no-JS case still follow the link (Firefox 91, 2026-10-29).
- **Do** leave `env(safe-area-inset-*)` out. The viewport meta has no `viewport-fit=cover`, so the browser keeps the page inside the safe area and the value is always 0. Add the insets only together with `viewport-fit=cover`.
- **Do** keep the moderator's unapproved-content shortcut on the forum list out of the phone layout, as prosilver does: the amber `circle-question` link follows the last poster's name in the last-post line (`forumlist_body.html`), `hidden md:inline-flex`, with the same 24px icon and 44px area as the "View latest post" arrow beside it, and never gets a line of its own (that cost 24px on desktop, about 48px on a phone). A forum with no visible last post keeps the "N topics unapproved" note on phones, since that text is the only sign of those topics. On a phone a moderator reaches the queue from the MCP front page or a topic's marker in the MCP forum view (2026-10-29).
- **Do** mark an action link that core answers in JSON with `data-ajax` and leave the request to `theme.js` (the counterpart of core's `phpbb.ajaxify()`; no second script). Types: `true` (bump, quick-mod actions: the request and core's message; with `data-refresh="true"` the page follows core's `REFRESH_DATA` once the message closes), `toggle_link` (watch / unwatch: swaps `href` with `data-toggle-url` and the label with `data-toggle-text`), `alt_text` (bookmark: label from `data-alt-text`), `zebra` (friend or foe: the links give way to core's message) and `notification.mark_all_read` (every listed notification shows as read). `toggle_link` and `alt_text` change every element matching `data-update-all` (else the link alone) and toggle `data-toggle-class` on it and `data-toggle-icon-class` on its icon. `mark_forums_read`, `mark_topics_read`, `vote_poll` and `notification.mark_read` have handlers of their own. When core asks for confirmation (`confirm_box()`) its form (`confirm_body.html` without the page; `ajax_layout.html.twig` strips the layout) opens in a `c-confirm-dialog` `alertdialog` named by `#confirm_title` and `#confirm_text`, and is posted from there; "No" and a backdrop click just close it, and focus returns to the link (to the dropdown's button when the link sat in a dropdown, which closes first). A JSON error from core shows in an alert. A modifier-key or non-primary click, an answer that isn't JSON, a timeout, a missing `<dialog>` and the no-JS case all fall back to the plain link.
- **Don't** animate status indicators. The unread dot on forum and topic tiles is a still dot; the pulsing ring it once had looped for as long as the page was open (WCAG 2.2.2) and was removed (thirteenth audit, marc 2026-10-17). Unread is carried by the tile colour, the dot and the sr-only label.

### Don't:
- **Don't** bring back prosilver's glossy gradients, bevels or tiny body text, and don't add gradients beyond the category bar and hero band.
- **Don't** let a page read as a SaaS dashboard: no stat-tile grids, no admin-panel chrome around conversation.
- **Don't** turn lists into a social feed: no endless avatar-first stream in place of forums, topics and pages.
- **Don't** use a second accent colour for emphasis. Sky, amber, red, purple, emerald and orange are status colours with fixed meanings; no other hue is used except the letter-avatar tints, rose (one of those tints) for the birthday icon, and the amber search highlight (see Tertiary).
- **Don't** uppercase anything larger than a label.
- **Don't** mark popups up as ARIA menus. Every Neptune popup (quick links, the user menu, notifications, the phone menu, quick-mod, topic tools, PM tools, sort options) is a disclosure: a button with `aria-expanded` and `aria-controls` that shows a plain list of links or buttons in normal Tab order. Escape closes it and returns focus to the button; tabbing out closes it. `role="menu"`, `menuitem` and `aria-haspopup="true"` promise arrow-key navigation these panels don't have.
- **Don't** submit a form when a checkbox or select changes. Reloading on toggle is a change of context without warning (WCAG 3.2.2); put a Go button beside the control instead.
- **Don't** use shadow or palette class names that do not exist in Tailwind 3 (`shadow-xs`, `shadow-2xs`, invented shades); they render as nothing.
