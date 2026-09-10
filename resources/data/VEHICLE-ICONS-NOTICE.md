# Vehicle icon assets

Brand bodies in vehicle-brand-icons.json are selected, unmodified monochrome SVG data from @iconify-json/simple-icons 1.2.95 (Simple Icons 16.30.0), CC0-1.0, by Simple Icons Collaborators.

- Collection: https://icon-sets.iconify.design/simple-icons/
- Source/license: https://github.com/simple-icons/simple-icons/blob/develop/LICENSE.md
- Iconify data documentation: https://iconify.design/docs/icons/icon-data.html

Brand names and marks belong to their respective owners. Only the subset listed in vehicle-icons-map.json is shipped to the Laravel renderer. Yamaha uses yamahamotorcorporation, not the music-company icon. Unsupported brands use Lucide.

Lucide type SVG files are copied from the existing lucide-static 0.468.0 package; its ISC notice is retained in resources/icons/lucide/LICENSE and SVG headers.

Regenerate the local subset with npm run icons:build (also runs before npm run build). Adding a brand requires checking its exact slug in the installed Iconify collection and updating vehicle-icons-map.json. Generation fails on missing icons rather than silently creating invalid mappings. No Iconify runtime/CDN or per-card HTTP request is required.
