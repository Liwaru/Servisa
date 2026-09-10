import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = name => JSON.parse(fs.readFileSync(path.join(root, name), 'utf8'));
const mapping = read('resources/data/vehicle-icons-map.json');
const icons = read('node_modules/@iconify-json/simple-icons/icons.json');
const pkg = read('node_modules/@iconify-json/simple-icons/package.json');
const selected = {};
for (const slug of new Set(Object.values(mapping.brands))) {
    const icon = icons.icons[slug];
    if (!icon || /<(script|foreignObject|image|use)\b|\bon\w+\s*=|href\s*=/i.test(icon.body)) throw new Error(`Missing/unsafe icon: ${slug}`);
    selected[slug] = { body: icon.body, width: icon.width ?? icons.width ?? 24, height: icon.height ?? icons.height ?? 24 };
}
fs.writeFileSync(path.join(root, 'resources/data/vehicle-brand-icons.json'), JSON.stringify({ source: pkg.name, version: pkg.version, icons: selected }, null, 2) + '\n');
for (const name of new Set(Object.values(mapping.types))) {
    fs.copyFileSync(path.join(root, `node_modules/lucide-static/icons/${name}.svg`), path.join(root, `resources/icons/lucide/${name}.svg`));
}
console.log(`Generated ${Object.keys(selected).length} local brand logos and ${new Set(Object.values(mapping.types)).size} Lucide type icons.`);
