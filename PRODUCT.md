# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Primary: members and guests of a phpBB board, reading and posting on phones and desktops. When a design trade-off has to be made, they win.

Secondary, not the tie-breaker: board admins who install phpBB and brand the default style, and style and extension authors who build child styles and extensions on top of it.

## Product Purpose

Neptune is the new default style for phpBB 4.0. It replaces prosilver as what a fresh install looks like and brings phpBB to a modern look, built on Tailwind.

## Positioning

A clean break from prosilver: a modern forum first. Parity with prosilver is desirable, but it can be dropped where it holds the design back. Prosilver is the reference for which template variables, conditions and events exist, not for layout or interaction.

## Operating Context

- Neptune lives in `phpBB/styles/neptune/` (templates in `template/`, CSS in `theme/`) inside the phpBB repository.
- It covers the board's public and member surfaces: index, forum and topic views, posting, private messages, the User Control Panel, member list, search and notifications.
- Boards run in many languages, including right-to-left ones, and in light and dark themes.
- Admins brand a board through a child style; extensions inject markup through template events and include their own CSS and JS.

## Capabilities and Constraints

- Templates are Twig only. The legacy phpBB template syntax is not used in neptune.
- Tailwind 3.4; `theme/stylesheet.css` is compiled and never hand-edited.
- Direction-aware: logical (start/end) utilities and flow-aware icons, so RTL languages work.
- No hardcoded user-facing English; all text comes from language keys.
- No jQuery and none of prosilver's `core.js`, `forum_fn.js` or `ajax.js`. Ajax actions are implemented natively in `theme.js`.
- The brand colour resolves through the `--brand-*` custom properties, so a board can be re-coloured without a Tailwind rebuild. Neutrals are the slate scale.
- The board logo is a single overridable file (`imgs/svg/logo.svg`); the hero band below the bar is optional and replaceable by a child style.
- The page shell keeps what core and extensions depend on: the cron task, canonical and feed links, the web manifest, extension stylesheets and scripts, body classes, and template events under prosilver's event names. These are functional constraints, not parity for its own sake.
- Group-coloured usernames keep the admin's colour; in the dark theme `theme.js` lifts any below 4.5:1 by lightness only, keeping the hue.
- Browser support (decided 2026-10-23): current evergreen browsers, with a floor of Safari and iOS 15.4, Chrome and Edge 90, Firefox 91 ESR (`browserslist` in `package.json`; the floor only drives Autoprefixer). It is not Tailwind's list (Tailwind 3 publishes none). It was chosen from caniuse usage data: everything below it is under 1% of global users, and these versions have `:is()`, `:where()`, `:focus-visible`, `aspect-ratio` and logical properties, which Tailwind 3.4 and Neptune rely on. Newer features (`:has()`, `<dialog>` before Firefox 98, `inert`, the Popover API, `requestSubmit` before Safari 16, `dvh`) are progressive enhancement: each has a fallback so the page stays usable and readable on the floor, and none may be the only way to do something. `:has()` states have `data-has-*` stand-ins set by `theme.js`. No IE 11, Opera Mini or UC Browser.
- Guests have no colour-scheme switch: decided 2026-10-23. The switch lives in the user menu (members only); a guest gets the light or dark theme their system asks for (`prefers-color-scheme`).
- A post's contact buttons (PM, email, website, contact profile fields) show from `md` up only: decided 2026-10-24, as in prosilver, which hides the poster details below 750px. On phones the poster strip keeps the avatar, name, rank and group; the profile page is the way to a member's contact options.
- Accesskeys stay as in prosilver, including the ones inside closed menus: decided 2026-10-24. Logout (`x`) and Print view (`p`) sit in closed dropdowns and still fire in Chromium (and `p` in Firefox), as in prosilver; the quick-reply `f` and `s` do too while the row is collapsed, which is the one difference (prosilver shows that row). Not limited to open containers: that is a script per menu for a shortcut few people use.
- The hero band stays outside the `<header>` landmark: decided 2026-10-25. `<header>` is `sticky top-0`, so closing it below the hero would make the hero stick to the viewport top; a wrapper breaks the sticky too. axe `region` reports the hero on every page and is accepted. A named `role="region"` or moving the title into the header was offered and not taken.
- List-row text links keep their look and size: decided 2026-10-26 (audit P2-2), after the 2026-10-18 comparison. No visual changes for WCAG 2.5.8; on a phone they stay a known AA gap (4px between 19px lines), as DESIGN.md records. Not an audit finding.
- Member-list contact links stay under 24px on a mouse: decided 2026-10-26. They are 17px lines stacked with no gap, so their hit areas overlap and only spacing would fix it, which is a visual change. Same accepted family as the list-row links; not an audit finding. The letter index, footer links and MCP "View post" arrow have invisible 24px areas.
- Deferred: ACP pages for choosing the base colour, logo and header image.
- No jumpbox (the "Jump to" forum dropdown), on any page: decided 2026-09-27. Core still builds its data (`make_jumpbox()`), but neptune ships no `jumpbox.html` and no template includes one. The MCP forum view keeps its own forum switcher.

## Brand Commitments

- The style is named neptune; the product is phpBB.
- The brand colour ramp is named `brand-*` in the Tailwind config, matching the `--brand-*` properties it resolves through.
- The default logo derives from the phpBB logo and takes the theme's colour.

## Evidence on Hand

- A local test board populated by phpBB's functional test fixtures, with prosilver installed alongside for comparison.
- Prosilver's templates in `phpBB/styles/prosilver/` as the reference for variables, conditions and events.
- No user research, analytics or testimonials are on hand; future work must not invent them.

## Product Principles

1. Readers and posters first. When members' needs conflict with admin or developer convenience, members win.
2. Modern forum over prosilver habit. Keep a prosilver behaviour because it serves people, not because it existed.
3. Every language, both directions, both themes. A design that only works in English, left-to-right or light mode is not finished.
4. Brandable without a build. An admin changes colour and logo through properties and files, not by recompiling.
5. Stay a platform. Extensions and child styles must keep working on top of the style.

## Accessibility & Inclusion

Text must clear 4.5:1 contrast (WCAG AA, normal text) in both light and dark themes. Motion respects `prefers-reduced-motion`. Right-to-left languages are a first-class requirement.
