(() => {
    'use strict';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const header = document.querySelector('.site-header');
    const menu = document.querySelector('#main-navigation');
    const toggle = document.querySelector('.menu-toggle');
    const closeMenu = () => {
        menu.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Buka menu');
    };
    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        menu.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    });
    menu.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            closeMenu();
            toggle.focus();
        }
    });
    document.addEventListener('click', event => {
        if (!header.contains(event.target)) closeMenu();
    });
    window.matchMedia('(min-width: 851px)').addEventListener('change', closeMenu);
    const updateHeader = () => header.classList.toggle('scrolled', window.scrollY > 12);
    window.addEventListener('scroll', updateHeader, { passive: true });
    updateHeader();

    if ('IntersectionObserver' in window && !reducedMotion.matches) {
        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.remove('is-pending');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08 });
        document.querySelectorAll('.reveal').forEach(element => {
            element.classList.add('is-pending');
            observer.observe(element);
        });
    }

    const visual = document.querySelector('.hero-visual');
    visual.addEventListener('pointermove', event => {
        if (reducedMotion.matches || event.pointerType !== 'mouse') return;
        const bounds = visual.getBoundingClientRect();
        visual.style.setProperty('--mx', ((event.clientX - bounds.left) / bounds.width - 0.5) * 8 + 'px');
        visual.style.setProperty('--my', ((event.clientY - bounds.top) / bounds.height - 0.5) * 5 + 'px');
    }, { passive: true });
    visual.addEventListener('pointerleave', () => {
        visual.style.setProperty('--mx', '0px');
        visual.style.setProperty('--my', '0px');
    });

    document.querySelectorAll('.faq-toggle').forEach(button => {
        const answer = document.getElementById(button.getAttribute('aria-controls'));
        let closeTimer;
        button.addEventListener('click', () => {
            clearTimeout(closeTimer);
            const open = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(open));
            button.querySelector('span').textContent = open ? '−' : '+';
            if (open) {
                answer.hidden = false;
                // Establish the collapsed grid before transitioning to its natural height.
                void answer.offsetHeight;
                answer.classList.add('is-open');
            } else {
                answer.classList.remove('is-open');
                closeTimer = setTimeout(() => { answer.hidden = true; }, reducedMotion.matches ? 0 : 280);
            }
        });
    });

    const dialog = document.querySelector('.service-dialog');
    const title = dialog.querySelector('#dialog-title');
    const description = dialog.querySelector('[data-dialog-description]');
    const price = dialog.querySelector('[data-dialog-price]');
    const note = dialog.querySelector('[data-dialog-note]');
    const cta = dialog.querySelector('[data-dialog-cta]');
    document.querySelectorAll('[data-service-title]').forEach(button => {
        button.addEventListener('click', () => {
            title.textContent = button.dataset.serviceTitle;
            description.textContent = button.dataset.serviceDescription;
            price.textContent = 'Mulai Rp' + button.dataset.servicePrice;
            price.hidden = note.hidden = cta.hidden = false;
            dialog.showModal();
        });
    });
    document.querySelectorAll('[data-notice-title]').forEach(button => {
        button.addEventListener('click', () => {
            title.textContent = button.dataset.noticeTitle;
            description.textContent = 'Dokumen resmi belum tersedia pada versi presentasi ini. Konten akan ditambahkan sebelum layanan dipublikasikan.';
            price.hidden = note.hidden = cta.hidden = true;
            dialog.showModal();
        });
    });
    dialog.addEventListener('click', event => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) dialog.close();
    });
})();
