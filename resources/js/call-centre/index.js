// Call Centre UI prototype. Loaded only by the Call Centre and Communications prototype pages (see components/call-centre/shell.blade.php).
import './components';
import { createStore } from './store';

document.addEventListener('alpine:init', () => {
    window.Alpine.store('cc', createStore());
});

// These menus are at the end of the sidebar, so bring the current page's menu item into view.
document.addEventListener('alpine:initialized', () => requestAnimationFrame(() => {
    document.querySelector('.sidebar-submenu [aria-current="page"]')?.scrollIntoView({ block: 'nearest' });
}));
