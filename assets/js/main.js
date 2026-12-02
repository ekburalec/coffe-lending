import { initDesignTweaker } from './modules/design-tweaker.js';
import { initNotify } from './modules/notify.js';
import { initVisualEditor } from './modules/visual-editor.js';
import { initOrderPreview } from './modules/order-preview.js';
import { initOrderAvailability } from './modules/order-availability.js';
import { initCustomerOrderCancel } from './modules/customer-order-cancel.js';
import { initSiteNavigation } from './modules/site-navigation.js';
import { initFixedHeader } from './modules/fixed-header.js';
import { initAnnouncementBar } from './modules/announcement-bar.js';
import { initOrderDrawer } from './modules/order-drawer.js';

import { initReviewsCarousel } from './modules/reviews-carousel.js';
import { initSocialLinks } from './modules/social-links.js';
import { initFaq } from './modules/faq.js';
import { initCatalogAccordion } from './modules/catalog-accordion.js';
import { initScrollReveal } from './modules/scroll-reveal.js';

document.addEventListener('DOMContentLoaded', () => {
    initNotify();
    initDesignTweaker();
    initVisualEditor();
    initOrderPreview();
    initOrderAvailability();
    initCustomerOrderCancel();
    initSiteNavigation();
    initAnnouncementBar();
    initFixedHeader();
    initOrderDrawer();
    initReviewsCarousel();
    initSocialLinks();
    initFaq();
    initCatalogAccordion();
    initScrollReveal();
});
