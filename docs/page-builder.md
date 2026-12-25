# Page Builder

**Design > Page Builder** builds pages out of blocks: headings, texts, pictures, banners, columns, products and more. You see the real page of your shop while you work. You drag blocks in, click a text to change it, and press **Publish**. No code is needed.

![The Page Builder with a banner selected](page-builder.png)

You can build:

- the home page, one for each store
- the pages of **Catalog > Information**, such as About us
- campaign pages: new pages for an offer, a season or an advertisement

Nothing changes by itself. A page looks as before until you open it here and publish it, and one click brings the old page back. The product, category, cart and checkout pages, the header and the footer come from your [theme](themes.md). Colours and fonts come from the [Theme Builder](theme-builder.md), so a page follows when you change them.

## Your first page

1. Open **Design > Page Builder** and choose a page.
2. Choose how to start: the page as it is now, one of eight ready designs, or an empty page.
3. Click a part of the page. Its settings open on the right. Change texts in the page itself or in the settings.
4. Drag a block from the left to its place, or click it to add it below what is selected. **Designs** has ready sections, such as a big banner, three steps or questions and answers.
5. Press **Publish**. A list tells you what is worth a look first, such as a button without a link.

The words in the ready designs say what to write there. Replace them before you publish.

Everything also works on a tablet or a phone: **Blocks**, **Structure** and **Settings** are at the bottom of the screen.

## Blocks

A page is made of **sections**, strips with their own background. Everything else goes into sections.

| Group | Blocks |
|---|---|
| Layout | Section, columns (two to six), box, space, line |
| Texts and pictures | Heading, text, list, quote, picture, banner, buttons, icons with text, questions and answers |
| Shop | Products, one product, categories, brands, any module of **Design > Layouts** |
| Information pages | The text of the page from **Catalog > Information** |
| Extensions | Blocks that your [extensions](extensions.md#blocks-for-the-page-builder) add |

- **Products** shows the newest products, those on sale, the best sellers, a category, a brand, or products that you choose one by one. Prices, stock and customer groups are always those of the shop.
- A section whose lists have nothing to show, such as "On sale" without a sale, stays away with its heading until there is something.
- **Structure** on the left shows all blocks of the page as a list. It is the easiest way to find or move a block.
- Under **Show** a block can be hidden on phones, tablets or computers, and get a name for links: with the name `delivery`, a link to `#delivery` leads there.

## Languages

There is one layout for all languages. Each text has its own words in each language: choose the language at the top and write. Where a text is empty, visitors read the one in the main language of the shop, and the editor says so.

A block can also be shown in some languages only, under **Show**. When you add a ready design, it comes in every language that has a language pack.

## Drafts, dates and older versions

- **The page is saved while you work**, as a draft. Visitors see the draft only after you publish it.
- **Preview** (the eye) opens the page in a new tab, as visitors will see it. Only people who are logged in to the admin can open it.
- **Publish at a date and time.** The page changes at that moment, also when nobody is logged in. You can keep working on the next version meanwhile: visitors get the page as it was when you chose the date.
- **Older versions**, under **More** (the three dots), has the last 50 versions. Look at one and use it again.
- **Bring the old page back**, in the same menu, shows the page as it was before the Page Builder. Your work stays as a draft.
- When you are logged out or the connection fails, the browser keeps your changes and offers them the next time you open the page.

When somebody else has the page open, the editor says who. You can look, or take the page over. Work that the other person did not save yet is kept in the older versions.

## Campaign pages

Press **New campaign page**, give it a name and choose a design. The address comes from the name, or write your own, such as `summer-sale`. Nobody can open the page until you publish it.

No menu lists a campaign page. People come from your link, your advertisement or a search engine: a published page is in the sitemap. **Take the page offline**, under **More**, hides it again and keeps your work.

An information page can stay out of the menus as well: switch off **Show in Menus** in its form.

## Search engines

A page made here is normal HTML that the server sends complete. Each page should have one **main heading**; other headings start at H2. The title, the description and the address are where they were: in **Catalog > Information** for pages, and in **System > Settings** for the home page. The questions of a "Questions and answers" block are given to search engines as structured data, and the text is in `llms-full.txt`.

Pictures get a size for each screen and wait until they are needed. Write what a picture shows in **What the picture shows**, for people who cannot see it.

## Who may do what

**System > Users > User Groups** has two rights:

| Right | |
|---|---|
| `design/page_builder` | Access: open the list and look at pages. Modify: change drafts, make and delete campaign pages. |
| `design/page_publish` | Access and modify: publish, set a date, bring the old page back |

So somebody can prepare pages, and somebody else publishes them. After the update to 3.0.0, groups that could change the Theme Builder have both.

## Keyboard

| Keys | |
|---|---|
| `Ctrl Z`, `Ctrl Shift Z` | Undo, redo |
| `Ctrl S` | Save now |
| `Ctrl C`, `Ctrl V`, `Ctrl D` | Copy, paste or duplicate the block, also on another page |
| `Alt ↑`, `Alt ↓` | Move the block |
| `Delete` | Delete the block |
| `Esc` | Leave the text, then select what the block is in |

On a Mac, use `⌘` for `Ctrl`.

## Good to know

- **The admin and the shop need the same address**, with or without `www`, or the page cannot be shown in the editor.
- **Dates** need the [cron job](install.md#add-the-cron-job) to be exact. Without it, the page changes with the first visitor after the date.
- **Safe texts.** Scripts, forms and frames in a text are removed when it is saved. For code of your own, use **Design > Custom Code**.
- A block of an extension that you removed stays in the page and is not shown. It is there again when you install the extension again.
- A page can have up to 250 blocks.

## For developers

Pages are data: blocks with settings, as JSON in the tables `builder_page` and `builder_revision`. They survive updates and a change of theme. The server draws each block with a Twig template, and visitors load no script of the Page Builder.

- [Blocks for the Page Builder](extensions.md#blocks-for-the-page-builder): add your own in an extension
- [Pages of the Page Builder](themes.md#pages-of-the-page-builder): templates and styles in a theme
