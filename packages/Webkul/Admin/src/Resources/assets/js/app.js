/**
 * This will track all the images and fonts for publishing.
 */
import.meta.glob(["../images/**", "../fonts/**"]);

/**
 * Main vue bundler.
 */
import { createApp } from "vue/dist/vue.esm-bundler";

/**
 * Main root application registry.
 */
window.app = createApp({
    data() {
        return {
            sidebarTouchActive: false,
            sidebarHovered: false,
            sidebarFocused: false,
            expandedSidebarMenu: '',
        };
    },

    computed: {
        sidebarExpanded() {
            return this.sidebarHovered || this.sidebarFocused || this.sidebarTouchActive;
        },
    },

    mounted() {
        this.expandedSidebarMenu = this.$refs.sidebar?.querySelector('[data-active-submenu]')?.dataset.menuKey || '';
        window.addEventListener('resize', this.updateSidebarViewport);
        window.addEventListener('pointerdown', this.onSidebarPointerDown);
    },

    beforeUnmount() {
        window.removeEventListener('resize', this.updateSidebarViewport);
        window.removeEventListener('pointerdown', this.onSidebarPointerDown);
    },

    methods: {
        onSubmit() {},

        onInvalidSubmit({ values, errors, results }) {
            setTimeout(() => {
                const errorKeys = Object.entries(errors)
                    .map(([key, value]) => ({ key, value }))
                    .filter(error => error["value"].length);

                let firstErrorElement = document.querySelector('[name="' + errorKeys[0]["key"] + '"]');

                firstErrorElement.scrollIntoView({
                    behavior: "smooth",
                    block: "center"
                });
            }, 100);
        },

        updateSidebarViewport() {
            if (window.innerWidth < 1024) {
                this.sidebarHovered = false;
                this.sidebarFocused = false;
                this.sidebarTouchActive = false;
            }
        },

        onSidebarEnter(event) {
            if (event.pointerType === 'mouse' || event.pointerType === 'pen') {
                this.sidebarHovered = true;
            }
        },

        onSidebarLeave() {
            this.sidebarHovered = false;
        },

        onSidebarFocusIn(event) {
            // Keyboard navigation should keep the menu readable, but a mouse click
            // must not prevent automatic collapse when the pointer leaves.
            this.sidebarFocused = event.target.matches(':focus-visible');
        },

        onSidebarFocusOut(event) {
            if (!event.currentTarget.contains(event.relatedTarget)) {
                this.sidebarFocused = false;
            }
        },

        onSidebarPointerDown(event) {
            const sidebar = this.$refs.sidebar;
            if (!sidebar) return;

            if (!sidebar.contains(event.target)) {
                this.sidebarTouchActive = false;
                return;
            }

            this.sidebarFocused = false;
            // Large touchscreens have no hover. A tap opens the menu only
            // until the next outside tap, rather than pinning the sidebar.
            this.sidebarTouchActive = event.pointerType === 'touch';
        },

        toggleSidebarMenu(key) {
            this.expandedSidebarMenu = this.expandedSidebarMenu === key ? '' : key;
        },
    },
});

/**
 * Global plugins registration.
 */
import Admin from "./plugins/admin";
import Axios from "./plugins/axios";
import Emitter from "./plugins/emitter";
import Flatpickr from "./plugins/flatpickr";
import VeeValidate from "./plugins/vee-validate";
import CreateElement from "./plugins/createElement";
import Draggable from "./plugins/draggable";
import VueCal from "./plugins/vue-cal";
import LeadsSync from "./plugins/leads-sync";
import CrmRealtime from "./plugins/crm-realtime";
import ScheduleZones from "./scheduling/components";

[
    Admin,
    Axios,
    Emitter,
    CreateElement,
    Draggable,
    Flatpickr,
    VeeValidate,
    VueCal,
    LeadsSync,
    CrmRealtime,
    ScheduleZones,
].forEach((plugin) => app.use(plugin));

/**
 * Global directives.
 */
import Debounce from "./directives/debounce";
import DOMPurify from "./directives/dompurify";
import ToolTip from "./directives/tooltip";

app.directive("debounce", Debounce);
app.directive("safe-html", DOMPurify);
app.directive("tooltip", ToolTip);

export default app;

