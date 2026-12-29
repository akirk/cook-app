(() => {
    const dialog = document.querySelector('[data-food-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const form = dialog.querySelector('form');
    const date = form.elements.namedItem('food[date]');
    let automaticDate = true;
    document.querySelectorAll('[data-food-add]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            form.reset();
            automaticDate = true;
            form.elements.namedItem('food[food_id]').value = link.dataset.foodId;
            dialog.querySelector('[data-food-selection]').textContent = link.dataset.foodName + ' — ' + link.dataset.foodServing;
            dialog.showModal();
        });
    });
    date.addEventListener('input', () => { automaticDate = false; });
    form.elements.namedItem('food[kind]').addEventListener('change', event => {
        if (automaticDate) date.value = event.target.value === 'eaten' ? dialog.dataset.today : dialog.dataset.tomorrow;
    });
    dialog.querySelector('[data-food-close]').addEventListener('click', () => dialog.close());
})();
