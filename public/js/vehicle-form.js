(() => {
    'use strict';
    for (const form of document.querySelectorAll('[data-vehicle-form]')) {
        const source = form.querySelector('[data-vehicle-icon-map]');
        if (!source) continue;
        let mapping;
        try { mapping = JSON.parse(source.textContent); } catch { continue; }
        const brandInput = form.querySelector('[name="merk"]');
        const brandPreview = form.querySelector('[data-brand-preview]');
        const typePreview = form.querySelector('[data-type-preview]');
        const brandText = form.querySelector('[data-brand-text]');
        const brands = new Map([...form.querySelectorAll('[data-brand-template]')].map(t => [t.dataset.brandTemplate, t]));
        const types = new Map([...form.querySelectorAll('[data-type-template]')].map(t => [t.dataset.typeTemplate, t]));
        if (!brandInput || !brandPreview || !typePreview || !brandText) continue;
        const update = () => {
            const type = form.querySelector('[name="jenis_kendaraan"]:checked')?.value ?? 'mobil';
            const normalized = brandInput.value.trim().replace(/\s+/gu, ' ').toLowerCase();
            const brand = Object.hasOwn(mapping.aliases, normalized) ? mapping.aliases[normalized] : normalized;
            const typeTemplate = types.get(type) ?? types.get('mobil');
            // Missing local brand assets render the selected vehicle type, never an empty slot.
            let template = brands.get(brand);
            if (template?.content.querySelector('[data-brand-icon="fallback"]')) template = null;
            template ??= typeTemplate;
            if (template) brandPreview.replaceChildren(template.content.cloneNode(true));
            if (typeTemplate) typePreview.replaceChildren(typeTemplate.content.cloneNode(true));
            brandText.textContent = brandInput.value.trim() || 'Merek kendaraan';
        };
        brandInput.addEventListener('input', update);
        form.querySelectorAll('[name="jenis_kendaraan"]').forEach(input => input.addEventListener('change', update));
        update();
    }
})();
