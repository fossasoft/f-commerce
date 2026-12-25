# Theme builder

Design > Theme Builder changes how the shop looks without touching code. The preview on the right shows the real shop and changes as you go. Visitors see nothing until you press **Save**.

## What you can change

| Setting | |
|---|---|
| Presets | Eight ready made looks: Neutral, Ocean, Forest, Sunset, Rose, Violet, Classic and Mono. A preset sets the colours, corners and font. Change anything after picking one. |
| Colours | Eleven colours, for a light and a dark palette: buttons and links, text on buttons, page background, text, cards and menus, soft background, soft text, hover, borders, errors and success. The other shades follow from these. |
| Corner radius | From square (0) to very round (2 rem) |
| Font | Inter (included with f-commerce), System, Humanist, Serif, Rounded or Monospace. These need no download: the shop never loads fonts from other sites. |
| Text size | 12 to 20 pixels |
| Page width | The widest the page gets, 960 to 1920 pixels |
| Colour mode | Light, Dark, or Follow visitor (dark when the visitor's device is set to dark) |
| Custom CSS | Added after everything else. Use the variables, such as `var(--primary)` or `var(--radius)`. |

The preview can show the home page, a category, a product and the cart, at desktop, tablet and phone widths.

Each store has its own theme: pick the store at the top when you have more than one.

## Export and import

**Export** downloads the theme as a JSON file. **Import** loads one into the builder. Save to use it. Use this to copy a look to another shop, or to keep a copy before you experiment.

```json
{
  "preset": "ocean",
  "light": { "primary": "#1d4ed8", "background": "#ffffff", "...": "..." },
  "dark": { "primary": "#60a5fa", "background": "#0b1120", "...": "..." },
  "mode": "auto",
  "radius": 0.75,
  "font": "inter",
  "text_size": 14,
  "container": 1280,
  "css": ""
}
```

## How it works

The theme is saved as a store setting. The shop prints it as CSS variables in a `<style id="fc-theme">` element right after its stylesheet. Every part of the shop uses these variables, so one colour changes everywhere. When the theme equals the default look, nothing is printed.

The preview needs the shop and the admin on the same address. When they are not, the preview changes after you save.

## Going further

The theme builder covers colours and shapes. For other changes:

- **[Page Builder](page-builder.md)** (Design > Page Builder) builds the home page, information pages, campaign pages and product pages out of blocks.
- **Layouts** (Design > Layouts) choose which modules show on which pages.
- **Theme Editor** (Design > Theme Editor) changes single templates. Changes are stored in the database, so updates keep them.
- **A theme extension** can replace templates and styles. See [extensions](extensions.md).
- **The design system** lives in `design/tokens.css` and `design/components.css`. See [development](development.md).
