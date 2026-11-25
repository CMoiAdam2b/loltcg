import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';

const initCardPreviews = () => {
    const dialog = document.querySelector('[data-card-preview-dialog]');
    const content = dialog?.querySelector('[data-card-preview-content]');
    if (!dialog || !content || dialog.dataset.initialized === 'true') {
        return;
    }

    dialog.dataset.initialized = 'true';
    let activeTrigger = null;

    const openPreview = (source) => {
        activeTrigger = source;
        const previewCard = source.cloneNode(true);
        previewCard.classList.add('tcg-grid-card--preview');
        previewCard.removeAttribute('tabindex');
        previewCard.removeAttribute('role');
        previewCard.removeAttribute('data-card-preview');
        previewCard.setAttribute('aria-hidden', 'true');

        const image = previewCard.querySelector('img');
        if (image) {
            image.removeAttribute('loading');
            image.draggable = false;
        }

        content.replaceChildren(previewCard);
        dialog.showModal();

        if (previewCard.classList.contains('tcg-grid-card--holographic')) {
            let dragStartX = 0;
            let dragStartY = 0;

            const resetTilt = () => {
                previewCard.style.setProperty('--card-tilt-x', '0deg');
                previewCard.style.setProperty('--card-tilt-y', '0deg');
            };

            previewCard.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) {
                    return;
                }

                event.preventDefault();
                dragStartX = event.clientX;
                dragStartY = event.clientY;
                previewCard.classList.add('is-dragging');
                previewCard.setPointerCapture(event.pointerId);
            });

            previewCard.addEventListener('pointermove', (event) => {
                if (!previewCard.hasPointerCapture(event.pointerId)) {
                    return;
                }

                const bounds = previewCard.getBoundingClientRect();
                const deltaX = (event.clientX - dragStartX) / (bounds.width / 2);
                const deltaY = (event.clientY - dragStartY) / (bounds.height / 2);
                const tiltX = Math.max(-1, Math.min(1, deltaX)) * 12;
                const tiltY = Math.max(-1, Math.min(1, deltaY)) * -12;

                previewCard.style.setProperty('--card-tilt-x', `${tiltX}deg`);
                previewCard.style.setProperty('--card-tilt-y', `${tiltY}deg`);
            });

            previewCard.addEventListener('pointerup', (event) => {
                previewCard.classList.remove('is-dragging');
                if (previewCard.hasPointerCapture(event.pointerId)) {
                    previewCard.releasePointerCapture(event.pointerId);
                }
                resetTilt();
            });

            previewCard.addEventListener('lostpointercapture', () => {
                previewCard.classList.remove('is-dragging');
                resetTilt();
            });
        }
    };

    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
        }
    });

    document.addEventListener('click', (event) => {
        const source = event.target instanceof Element
            ? event.target.closest('[data-card-preview]')
            : null;
        if (source && !dialog.open) {
            openPreview(source);
        }
    });

    document.addEventListener('keydown', (event) => {
        const source = event.target instanceof Element
            ? event.target.closest('[data-card-preview]')
            : null;
        if (source && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            if (!dialog.open) {
                openPreview(source);
            }
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        content.replaceChildren();
        if (activeTrigger) {
            activeTrigger.focus();
            activeTrigger = null;
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCardPreviews, { once: true });
} else {
    initCardPreviews();
}

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');
