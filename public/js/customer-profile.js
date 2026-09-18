export function validateProfilePhoto(file) {
    if (!file) return '';
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || !/\.(jpe?g|png|webp)$/i.test(file.name)) {
        return 'Pilih foto JPG, JPEG, PNG, atau WebP.';
    }
    return file.size > 2 * 1024 * 1024 ? 'Ukuran foto maksimal 2 MB.' : '';
}

export function initializeProfile(root, urls = URL) {
    const panel = root.querySelector('[data-profile-edit]');
    const form = root.querySelector('[data-profile-form]');
    const trigger = root.querySelector('[data-profile-edit-open]');
    const fileInput = root.querySelector('[data-profile-photo]');
    const preview = root.querySelector('[data-profile-photo-preview]');
    const initial = root.querySelector('[data-profile-photo-initial]');
    const error = root.querySelector('[data-profile-photo-error]');
    const filename = root.querySelector('[data-profile-photo-name]');
    const originalPhoto = preview.getAttribute('src');
    let objectUrl;
    const releasePreview = () => {
        if (objectUrl) urls.revokeObjectURL(objectUrl);
        objectUrl = null;
    };
    const restorePreview = () => {
        releasePreview();
        if (originalPhoto) preview.src = originalPhoto;
        else preview.removeAttribute('src');
        preview.hidden = !originalPhoto;
        initial.hidden = !!originalPhoto;
    };
    trigger.addEventListener('click', () => {
        panel.open = true;
        form.querySelector('[name="nama_lengkap"]').focus({ preventScroll: true });
    });
    form.addEventListener('reset', () => {
        restorePreview();
        fileInput.setCustomValidity('');
        error.textContent = '';
        filename.textContent = '';
        panel.open = false;
        trigger.focus({ preventScroll: true });
    });
    fileInput.addEventListener('change', () => {
        restorePreview();
        const file = fileInput.files?.[0];
        const message = validateProfilePhoto(file);
        fileInput.setCustomValidity(message);
        error.textContent = message;
        filename.textContent = file?.name || '';
        if (message || !file) return;
        objectUrl = urls.createObjectURL(file);
        preview.src = objectUrl;
        preview.hidden = false;
        initial.hidden = true;
    });
    preview.addEventListener('error', () => {
        if (!objectUrl) return;
        restorePreview();
        const message = 'Foto tidak dapat dibaca. Silakan pilih gambar lain.';
        fileInput.setCustomValidity(message);
        error.textContent = message;
    });
    root.querySelector('[data-location-picker]').addEventListener('location:change', event => {
        reflectSavedLocation(root, event.currentTarget);
    });
    // Revoke only temporary local previews; form text remains available in bfcache.
    window.addEventListener('pagehide', () => {
        restorePreview();
        fileInput.value = '';
        fileInput.setCustomValidity('');
        error.textContent = '';
        filename.textContent = '';
    });
    if (panel.open) form.querySelector('[aria-invalid="true"]')?.focus({ preventScroll: true });
}

export function reflectSavedLocation(root, picker) {
    // Existing picker emits after its PATCH succeeds. Failed/pending saves keep mustSave=true.
    const message = picker.querySelector('[data-save-status]').textContent;
    if (picker.dataset.mustSave !== 'false' || picker.dataset.valid !== 'true' || !message) return false;
    const address = picker.querySelector('[data-location-address]').value;
    const detail = picker.querySelector('[data-location-detail]').value;
    const latitude = picker.querySelector('[data-latitude]').value;
    const longitude = picker.querySelector('[data-longitude]').value;
    root.querySelector('[data-profile-location-summary]').hidden = false;
    root.querySelector('[data-profile-location-empty]').hidden = true;
    root.querySelector('[data-profile-location-address]').textContent = address;
    root.querySelector('[data-profile-personal-address]').textContent = address;
    const detailNode = root.querySelector('[data-profile-location-detail]');
    detailNode.textContent = detail;
    detailNode.hidden = !detail.trim();
    const profileAddress = root.querySelector('[data-profile-form] [name="alamat"]');
    if (profileAddress.value === profileAddress.defaultValue) profileAddress.value = address;
    profileAddress.defaultValue = address;
    picker.querySelector('[data-set-primary]').textContent = 'Ubah Lokasi';
    picker.querySelector('[data-location-editor]').hidden = true;
    const feedback = root.querySelector('[data-profile-location-feedback]');
    feedback.textContent = message;
    feedback.hidden = false;
    const holder = root.querySelector('[data-profile-map-holder]');
    if (!holder.querySelector('[data-location-readonly]')) holder.append(root.querySelector('[data-profile-map-template]').content.cloneNode(true));
    const map = holder.querySelector('[data-location-readonly]');
    map.dataset.latitude = latitude;
    map.dataset.longitude = longitude;
    map.dispatchEvent(new Event('servisa:readonly-map-refresh', { bubbles: true }));
    return true;
}

if (typeof document !== 'undefined') document.querySelectorAll('[data-customer-profile]').forEach(root => initializeProfile(root));
