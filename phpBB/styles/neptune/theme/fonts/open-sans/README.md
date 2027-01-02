# Open Sans

Font files for the neptune style. Open Sans is licensed under the SIL Open Font License,
Version 1.1; the full text is in `OFL.txt` and must stay with these files.

- Source: https://github.com/googlefonts/opensans (commit bd7e3763), the variable fonts
  `OpenSans[wdth,wght].ttf` and `OpenSans-Italic[wdth,wght].ttf`.
- Changes: the width axis is fixed at 100 (normal) and the weight axis (300–800) is kept;
  each style is split into one WOFF2 file per script so a browser downloads only the scripts
  a page uses; hinting is removed.
- The `@font-face` rules that load these files are at the top of `../../main.css`.
