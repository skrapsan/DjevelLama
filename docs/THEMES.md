# Making a theme package

A theme package is a ZIP file that an administrator installs under **Administration → Install or remove theme packages**. To begin, download one of the ready-made themes from that page, change it and install it again.

```
my-theme.zip
  theme.css      the style sheet
  theme.yaml     what the theme is called (optional)
  fonts/…        WOFF2 or WOFF
  pictures/…     JPEG, PNG, WebP or GIF
  LICENSE.txt    of the fonts, if they have one
```

`theme.yaml`:

```yaml
name: Winter court
about: Frost blue and silver
author: Your name
```

## The style sheet

It is read after DjevelLama's own. Most themes only need to give other values to the names at the top, which is also what keeps working when DjevelLama is updated. The plain theme on the page above has all of them, with explanations.

```css
@font-face { font-family: 'Frost'; src: url(fonts/frost.woff2) format('woff2'); }
:root {
  --page: light-dark(#eef4f8, #0d151c);
  --ink: light-dark(#16242d, #dbe7ec);
  --page-image: url(pictures/snow.webp) center / cover no-repeat fixed;
  --serif: Frost, Georgia, serif;
}
```

`light-dark()` gives a colour for light and one for dark. If the colours are written like this, the page for packages also shows a warning when text, headings or links are hard to read. Other CSS works too, but what things are called on the pages can change in a new version.

## What is not allowed

CSS can be used to tell another site what people read. Therefore:

- Everything in `url()` must be a file in the package, or a small picture written as `data:image/…`. Files that the style sheet does not use are left out.
- `@import`, `image-set()`, `image()` and `src()` cannot be used. Put everything in `theme.css`.
- Backslashes can only be used in quotes, such as `content: "\2605"`.

A file may have 60 fonts and pictures and 20 MB in all, and the style sheet 500 kB.

## If something goes wrong

Add `?theme=none` to any address to see that page without a theme. The page for theme packages never has one.
