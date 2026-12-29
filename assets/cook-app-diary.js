(() => {
    const editor = document.getElementById('entry-editor');
    if (!editor) return;
    const form = editor.querySelector('form');
    const food = form.elements.namedItem('food[food_id]');
    const quick = editor.querySelector('[data-quick-entry]');
    const help = editor.querySelector('[data-saved-food-help]');
    const description = form.elements.namedItem('food[name]');
    function updateFood() {
        const isQuick = food.value === '0';
        quick.hidden = !isQuick;
        quick.open = isQuick;
        help.hidden = isQuick;
        description.required = isQuick;
    }
    food.addEventListener('change', updateFood);
    updateFood();
    function openHash() {
        const target = ['#entry-editor', '#diary-target'].includes(location.hash) ? document.getElementById(location.hash.slice(1)) : null;
        if (target) target.open = true;
    }
    document.querySelectorAll('[data-diary-add]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || editor.dataset.editing === 'true') return;
            event.preventDefault();
            editor.open = true;
            if (link.dataset.mealSlot) form.elements.namedItem('food[slot]').value = link.dataset.mealSlot;
            editor.scrollIntoView({ block: 'start', behavior: 'smooth' });
            food.focus({ preventScroll: true });
        });
    });
    window.addEventListener('hashchange', openHash);
    openHash();
})();
