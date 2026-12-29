const DEFAULT_OPTIONS = {
    placement: 'top', trigger: 'hover', html: false, content: '', interactive: false,
    delay: { show: 180, hide: 220 },
};

const getOptions = (binding) => {
    const value = typeof binding.value === 'object' ? binding.value : { content: binding.value };
    return { ...DEFAULT_OPTIONS, ...value, delay: { ...DEFAULT_OPTIONS.delay, ...(value?.delay || {}) } };
};

const setContent = (tooltip, options) => {
    const inner = tooltip.querySelector('.tooltip-inner');
    if (!inner) return;
    if (options.html) inner.innerHTML = options.content;
    else inner.textContent = options.content;
};

const initTooltip = (el, binding) => {
    const options = getOptions(binding);
    let state = el._tooltipState;

    if (!state) {
        const tooltip = document.createElement('div');
        tooltip.id = 'tooltip-' + Math.random().toString(36).substring(2, 9);
        tooltip.className = 'max-w-[min(320px,calc(100vw-24px))] break-words rounded-lg bg-gray-800 px-4 py-3 text-sm leading-snug text-white shadow-xl transition-opacity duration-150';
        Object.assign(tooltip.style, { display: 'none', position: 'fixed', zIndex: '10050', opacity: '0' });
        const inner = document.createElement('div'); inner.className = 'tooltip-inner';
        const arrow = document.createElement('div'); arrow.className = 'tooltip-arrow absolute h-0 w-0 border-solid';
        tooltip.append(inner, arrow); document.body.appendChild(tooltip);
        state = { tooltip, options, showTimer: null, hideTimer: null, visible: false };
        el._tooltipState = state; el._tooltip = tooltip;

        const hide = () => {
            clearTimeout(state.showTimer); clearTimeout(state.hideTimer); state.visible = false;
            tooltip.style.opacity = '0';
            state.hideTimer = setTimeout(() => { if (!state.visible) tooltip.style.display = 'none'; }, 160);
        };
        const scheduleHide = () => {
            clearTimeout(state.hideTimer);
            state.hideTimer = setTimeout(() => {
                if (!state.options.interactive || !tooltip.matches(':hover')) hide();
            }, state.options.delay.hide);
        };
        const position = () => {
            if (!state.visible || !el.isConnected) return;
            const r = el.getBoundingClientRect(), tr = tooltip.getBoundingClientRect(), gap = 9, margin = 8;
            let placement = state.options.placement || 'top';
            if (placement === 'top' && r.top - tr.height - gap < margin) placement = 'bottom';
            else if (placement === 'bottom' && r.bottom + tr.height + gap > innerHeight - margin) placement = 'top';
            let top = placement === 'bottom' ? r.bottom + gap : r.top - tr.height - gap;
            let left = r.left + (r.width - tr.width) / 2;
            top = Math.max(margin, Math.min(top, innerHeight - tr.height - margin));
            left = Math.max(margin, Math.min(left, innerWidth - tr.width - margin));
            tooltip.style.top = top + 'px'; tooltip.style.left = left + 'px';
            arrow.style.left = Math.max(12, Math.min(r.left + r.width / 2 - left, tr.width - 12)) + 'px';
            arrow.style.transform = placement === 'bottom' ? 'translateX(-50%) rotate(180deg)' : 'translateX(-50%)';
            arrow.style.top = placement === 'bottom' ? '-5px' : 'auto'; arrow.style.bottom = placement === 'top' ? '-5px' : 'auto';
            arrow.style.borderLeft = '5px solid transparent'; arrow.style.borderRight = '5px solid transparent';
            arrow.style.borderTop = placement === 'bottom' ? '5px solid #1f2937' : 'none';
            arrow.style.borderBottom = placement === 'top' ? '5px solid #1f2937' : 'none';
        };
        const show = () => {
            clearTimeout(state.hideTimer); state.visible = true; tooltip.style.display = 'block'; tooltip.style.opacity = '0'; position();
            requestAnimationFrame(() => { if (state.visible) tooltip.style.opacity = '1'; });
        };
        const onEnter = () => { clearTimeout(state.hideTimer); clearTimeout(state.showTimer); state.showTimer = setTimeout(show, state.options.delay.show); };
        const onLeave = () => { clearTimeout(state.showTimer); scheduleHide(); };
        const onTooltipEnter = () => clearTimeout(state.hideTimer);
        el.addEventListener('mouseenter', onEnter); el.addEventListener('mouseleave', onLeave);
        tooltip.addEventListener('mouseenter', onTooltipEnter); tooltip.addEventListener('mouseleave', onLeave);
        window.addEventListener('resize', position); window.addEventListener('scroll', position, true);
        state.cleanup = () => {
            clearTimeout(state.showTimer); clearTimeout(state.hideTimer);
            el.removeEventListener('mouseenter', onEnter); el.removeEventListener('mouseleave', onLeave);
            tooltip.removeEventListener('mouseenter', onTooltipEnter); tooltip.removeEventListener('mouseleave', onLeave);
            window.removeEventListener('resize', position); window.removeEventListener('scroll', position, true);
            tooltip.remove(); delete el._tooltipState; delete el._tooltip;
        };
    } else {
        state.options = options;
    }
    state.tooltip.style.pointerEvents = options.interactive ? 'auto' : 'none';
    setContent(state.tooltip, options);
};

export default {
    mounted(el, binding) { initTooltip(el, binding); },
    updated(el, binding) { initTooltip(el, binding); },
    unmounted(el) { el._tooltipState?.cleanup?.(); },
};
