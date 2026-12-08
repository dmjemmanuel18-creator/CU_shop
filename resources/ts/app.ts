const filters = document.querySelectorAll<HTMLButtonElement>('[data-filter]');
const products = document.querySelectorAll<HTMLElement>('[data-category]');
const emptyState = document.querySelector<HTMLElement>('[data-empty-state]');
const cartCount = document.querySelector<HTMLElement>('[data-cart-count]');
let itemsInBag = 0;

filters.forEach((filter) => {
    filter.addEventListener('click', () => {
        const category = filter.dataset.filter ?? 'all';
        let visibleProducts = 0;

        filters.forEach((button) => {
            const isSelected = button === filter;
            button.classList.toggle('is-active', isSelected);
            button.setAttribute('aria-pressed', String(isSelected));
        });

        products.forEach((product) => {
            const isVisible = category === 'all' || product.dataset.category === category;
            product.hidden = !isVisible;
            visibleProducts += Number(isVisible);
        });

        if (emptyState) {
            emptyState.hidden = visibleProducts > 0;
        }
    });
});

document.querySelectorAll<HTMLButtonElement>('[data-add-to-cart]').forEach((button) => {
    button.addEventListener('click', () => {
        itemsInBag += 1;

        if (cartCount) {
            cartCount.textContent = String(itemsInBag);
        }

        button.innerHTML = 'Added <span aria-hidden="true">✓</span>';
        button.classList.add('is-added');
        window.setTimeout(() => {
            button.innerHTML = 'Add to bag <span aria-hidden="true">+</span>';
            button.classList.remove('is-added');
        }, 1200);
    });
});
