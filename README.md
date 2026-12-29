# Cook App

- Contributors: akirk
- Tags: recipes, cooking, meal-planner, shopping-list, wp-app
- Requires at least: 6.0
- Requires PHP: 7.4
- Tested up to: 7.2
- Stable tag: 1.2.1
- License: GPL-2.0-or-later
- License URI: https://www.gnu.org/licenses/gpl-2.0.html

A personal cookbook for WordPress: store, import, categorize, scale, plan and shop from your own recipes.

## Description

[Try Cook App in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/akirk/cook-app/main/blueprint.json) · [Try it with demo data](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/akirk/cook-app/main/demo.json) · [Try it in OpenStation](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/akirk/cook-app/main/blueprint-openstation.json), the same app opened in desktop mode with the [OpenStation](https://github.com/WordPress/openstation) plugin.

Cook App gives your WordPress site a private recipe app at `/cook-app/`. Recipes are stored as WordPress content, with structured ingredients, instructions, categories, cuisines, tags, photos, serving sizes, prep and cook times, source URLs, and notes.

It is built for day-to-day cooking rather than public recipe blogging: save recipes from the web, scale portions while you cook, convert between metric and imperial units, track what you have cooked, plan meals for the week, and build a shopping list from the recipes you choose.

### Recipe storage

Each recipe is stored as a `cb-recipes` custom post type with recipe taxonomies for category, cuisine, tag, and ingredient. Shopping lists, week plans, and cooking history are stored as user-authored WordPress content so they remain tied to the signed-in user.

### Import recipes from the web

Paste a recipe URL and Cook App looks for machine-readable schema.org `Recipe` data expressed as JSON-LD, Microdata, or RDFa. It supports recipe sections, ingredient groups, instruction sections, and recipe images where the structured data exposes them. If automatic parsing is not enough, paste recipe text and preview the detected title, ingredients, and instructions before saving.

Recipe parsers are extensible through the `cook_app_load_recipe_parsers` action. Optional parser plugins can add support for other source formats without changing Cook App.

Photos can be sideloaded into the WordPress media library and used as the recipe's featured image.

### Cookbook backup and restore

In Settings, export recipes as standard schema.org Recipe JSON-LD for transfer to other recipe apps, or download a full Cook App backup for restoration on another installation. The [recipe export documentation](docs/recipe-interchange.md) explains compatibility and includes an example. Full backups store standard schema.org Recipe entries in `@graph`; a versioned `cookApp:backup` section preserves the extra Cook App data and exact recipe metadata. The same importer also accepts schema.org Recipe JSON-LD files without the Cook App section, reusing the web recipe parser for every recipe in the file. It also accepts [Mealie recipe-export ZIPs](docs/mealie-import.md), including bundled photos.

The [version 1 backup format and vocabulary](docs/backup-format-v1.md) documents the Cook App namespace, fields, and reference handling, with a [complete example export](docs/examples/cook-app-backup-v1.json).

Backups include your authored recipes, shopping lists (including checked items), meal plans, cooking history, recipe taxonomies and ingredient groups, unit preference, and household ingredients. References between restored entries are remapped to their new IDs.

Restore adds copies under the signed-in user without replacing existing content; repeating a restore creates duplicates. The unit preference is restored and household ingredients are merged. Backups are limited to 10 MB. JSON-LD photos are recorded as URLs, not embedded image files; restored recipes link to the original photo so you can upload it again. Backups are not offline media archives. CSV and other recipe apps' native file formats are not supported yet; recipe apps that export schema.org JSON-LD can already supply files for import.

### Cook with scaled ingredients

Recipe pages include live portion scaling. Enter the number of servings you want and Cook App rescales parsed ingredient amounts immediately. Unit display can be switched between metric and imperial globally in settings or per recipe while viewing it.

### Cooking mode and history

Cooking mode gives you a focused view with a large active step, step navigation, ingredient and instruction checkoffs, browser-saved progress, and screen wake lock where supported. When you finish, Cook App can save that you cooked the recipe. You can also add dated "cooked this" entries from recipe pages.

### Meal planning and shopping

Use the week planner to place recipes into breakfast, lunch, and dinner slots. Add a recipe's scaled ingredients, or a full week's planned recipes, to your personal shopping list. The shopping list combines compatible duplicate items and includes a focused shop mode with large tap targets, undo, and quick add.

### Ingredients and variations

Cook App can help you find recipes by ingredients you have on hand, allowing a configurable number of missing ingredients. Ingredient tools let you browse ingredient pages, replace an ingredient from a recipe view, and merge, group, or rename ingredient terms.

Recipe variations let you link adapted recipes to their originals. Use "Edit as variation" to create a prefilled child recipe from an existing one.

### Browser extension import

Choose **Save recipes from the web** at the top right of your recipe collection, then **Add to blummy**. Review the action and allow access to your site. While signed in to WordPress in the same browser, open a recipe and choose **Save as Recipe** in [Blummy](https://blummy.com/). The page HTML goes directly to Cook App, which returns a link to the new or existing recipe. This works without Friends.

With blummy 1.1.0 or later, hosted WordPress sites also offer **Add Cook tonight to blummy**. This separate action saves the recipe and adds it to the meal planner as dinner, with the date defaulting to today in your browser. You can change the date before sending. Already-saved recipes can also be planned. If dinner is occupied, the action keeps it and offers a link to the planner.

Cook App integrates with the [Friends browser extension](https://github.com/akirk/friends-browser-extension/). After authorizing the extension for your site, use the "Save as Recipe" action on a recipe page and Cook App will import the current page HTML.

On hosted WordPress sites, the same **Save recipes from the web** overlay also offers a **Save as Recipe** bookmarklet. Drag it to your bookmarks bar and use it on a recipe page to open Cook App's URL importer in a new tab without a browser extension. The bookmarklet sends the recipe URL; blummy can send the page HTML as well.

On **my.wordpress.net**, both blummy and the bookmarklet open a new tab through My Apps using `?myapps-i=cook-app&autoimport=1&source_url=…`. My Apps forwards the recipe URL to Cook App, which opens its importer (or the existing recipe if it was already saved). This sends only the URL, so pages requiring a login may not import. Temporary Playground previews still show the limitation explanation.

### AI and automation

When the WordPress Abilities API is available, Cook App registers abilities for recipes, week plans, and managing ingredients, categories, cuisines, and tags. This allows compatible AI assistants and automations to work with your saved recipes in a structured way.

### Features

- Store personal recipes in WordPress
- Import recipes from URLs or pasted recipe text
- Sideload recipe photos into the media library
- Categorize by category, cuisine, tag, and ingredient
- Support structured ingredients, instructions, and named recipe sections
- Scale servings live on recipe pages
- Convert between metric and imperial units
- Use cooking mode with step navigation and checkoffs
- Track cooking history
- Build a personal shopping list from scaled recipes
- Plan breakfast, lunch, and dinner for the week
- Find recipes by ingredients on hand
- Merge, group, rename, and replace ingredients
- Create and browse recipe variations
- Import from the Friends browser extension
- Integrate with Static Archive for portable recipe exports
- Translatable with the `cook-app` text domain

## Installation

1. Upload the `cook-app` directory to `wp-content/plugins/`
2. Activate the plugin
3. Visit `/cook-app/` on your site
4. Add a recipe manually or open `/cook-app/import` to import one from the web

## Frequently Asked Questions

### Where do I manage recipes?

Visit `/cook-app/` on your site after activating the plugin. The app uses WordPress users and permissions, but it is separate from your active theme.

### Can I import recipes from any website?

Cook App imports pages that expose schema.org `Recipe` data as JSON-LD, Microdata, or RDFa. Optional parser plugins can support additional formats. If a site cannot be parsed automatically, you can paste the recipe text and use the preview before saving.

### Does Cook App publish my recipes publicly?

Cook App is designed as a personal app. Recipes are stored in WordPress and viewed through the `/cook-app/` app by users with the required permissions.

### Can I switch between metric and imperial units?

Yes. Set your default in `/cook-app/settings`, or switch units while viewing a recipe.

### Can I plan ready-made meals and track what I ate?

Use the **Saved foods** overview and its **Add food** page for ready-made meals and regular favourites such as sandwiches. Save a portion description (for example, “1 package (400 g)” or “100 g”) and its calories, fat, saturated fat, carbohydrates, sugar, protein, fibre and salt. Unknown values stay blank; a known zero is entered as zero. Food-page import previews Austrian FatSecret nutrition summaries and schema.org nutrition data for review before saving. Shelfpedia product URLs use their barcode to retrieve Open Food Facts data directly because Shelfpedia blocks automated requests. Package nutrition is scaled from per-100 g/ml values, with product data and photo attribution retained. You can also upload a food photo. Imports retain the source URL and never assume the figures are per 100 g.

Each overview card has an **Add to day** button that opens a small form for the date, meal, portions and planned/eaten status. Each saved food can be added to any date and meal without entering its nutrition again. The library defaults to tomorrow’s lunch with one portion; use 0.5 for half a package. The **Food diary** supports multiple entries per meal, snacks, quick descriptions and past dates. Planned and eaten records are separate: “Mark as eaten” copies a planned portion, which can then be adjusted independently. Entries keep their original nutrition when the saved food changes or is archived.

An optional A–E grade is calculated using the updated (2023) Nutri-Score rules. Choose the correct product category, supply a numeric portion weight/volume and the qualifying fruit, vegetable and legume percentage, and complete the necessary nutrition values. Missing values are never treated as zero. Energy uses supplied kJ per 100 g/ml or a kcal conversion. The calculation handles general foods, cheese, red meat, fats/oils/nuts/seeds, beverages and plain water. Foods outside its scope remain ungraded. The grade is an app calculation rather than a copied packaging logo. See the [official methodology](https://www.santepubliquefrance.fr/sites/default/files/rdd/document/FAQ-updatedAlgo-V11.pdf).

The week planner shows planned foods alongside recipes. Set an optional daily calorie target in the diary to compare planned and eaten food totals against it. These totals cover food entries only; recipes do not yet have calculated nutrition. Unknown nutrition is marked incomplete. Week-copy actions and shopping-list generation continue to apply to recipes. Full backups include saved foods, diary entries and the calorie target.

### Can I see my food diary in My Apps and get reminders?

Enable **Food diary** in the My Apps widget picker. It shows today's calories, macros, progress against your target and up to three meals. Its settings switch between eaten and planned food; the plus action opens the diary's entry form.

Under **Settings → Food diary reminders**, choose an email reminder time and either “Only if I have not logged food today” or “Every day”. Reminders are off by default and use your WordPress account email. Planned meals do not suppress a missing-log reminder; food logged for a different date does not count for today. The schedule follows the site's timezone across daylight-saving changes. The email links to the diary and reminder settings. No more than one send attempt is made per day, including failed attempts.

Delivery uses WordPress's configured mail service and WP-Cron, so a quiet site can send late. Disabling reminders cancels their scheduled event; plugin deactivation removes its reminder events. Email consent is per site and is not included in cookbook backups, so restoring a backup does not enable reminders.

### Can I make a shopping list from a weekly meal plan?

Yes. Add recipes to the week planner, then add the planned recipes' ingredients to your shopping list.

### Does Cook App work with Static Archive?

Yes. If the Static Archive plugin is active, Cook App can opt recipes into the archive and render structured recipe content as HTML and Markdown.

### Is Cook App translatable?

Yes. The text domain is `cook-app`, and a German translation is included.

## Screenshots

1. A recipe page in Cook App, with its photo and the app navigation for recipes, shopping list, planner, cooking history and ingredients.
2. The same recipe on a phone, where the navigation wraps and the photo, times and servings stack.

## Changelog

### 1.2.1
- Add a Cook tonight action for blummy to save recipes and plan them for dinner on a chosen date.
- Move Save recipes from the web into the navigation.
- Use the shared recipe collection view for category pages.

### 1.2.0
- Add a configurable My Apps cookbook widget with latest, random, not recently cooked, and today's planned meal options, category filtering, and shuffle.
- Show upcoming planned meals in My Apps.
- Add recipe photos to compact view and group recipe actions in the navigation.
- Limit widget cooking-history queries to the recent date window.

### 1.1.1
- Add the Cookbook theme with a Classic alternative and improve recipe browsing.
- Add inline ingredient editing and merging.
- Make recipe taxonomies nonpublic and require wp-app 2.1 for protected attachment REST access.
- Move abilities to the `cook-app` namespace.
- Correct the plugin version and add release version checks.

### 1.1.0
- Add meal planning, shopping lists with shop mode, and recipe variations.
- Add step-by-step cooking mode and cooking history with notes.
- Improve ingredient management, recipe browsing, and structured recipe imports.
- Add JSON-LD recipe import/export, full cookbook backup and restore, and Mealie recipe-export ZIP imports with photos.
- Add the Abilities API, extensible recipe parsers, Static Archive integration, and German translations.
- Improve access controls and prepare the plugin for the WordPress.org directory.

### 1.0.0
- Initial release.

## Developer Notes

### App URLs

| URL | Page |
| --- | --- |
| `/cook-app/` | All recipes |
| `/cook-app/new` | Create a recipe |
| `/cook-app/import` | Import a recipe from a URL or pasted text |
| `/cook-app/shopping-list` | Personal shopping list |
| `/cook-app/planner` | Weekly meal planner |
| `/cook-app/foods` | Personal saved foods overview |
| `/cook-app/foods/new` | Add or import a food |
| `/cook-app/foods/{id}/edit` | Edit a food, nutrition, scoring inputs and photo |
| `/cook-app/diary` | Planned and eaten food, daily totals and calorie target |
| `/cook-app/cooked` | Cooking history |
| `/cook-app/by-ingredients` | Find recipes by ingredients on hand |
| `/cook-app/manage-ingredients` | Merge, group, and rename ingredients |
| `/cook-app/settings` | Unit preferences |

### Abilities API

When available, Cook App registers these abilities:

- `cook-app/search-recipes`
- `cook-app/get-recipe`
- `cook-app/save-recipe`
- `cook-app/import-recipe`
- `cook-app/create-recipe-variation`
- `cook-app/get-week-plan`
- `cook-app/save-week-plan`
- `cook-app/list-recipe-terms`
- `cook-app/merge-recipe-terms`
- `cook-app/update-recipe-term`
- `cook-app/delete-recipe-terms`

The four term abilities take `type` as `ingredients`, `categories`, `cuisines`, or `tags`. Merging ingredients updates saved ingredient IDs while keeping each recipe's original wording. Deletion accepts only unused entries.

### Static Archive Integration

Cook App integrates with Static Archive by making recipe posts available for archive generation and by rendering structured recipe meta as Static Archive HTML and Markdown.
