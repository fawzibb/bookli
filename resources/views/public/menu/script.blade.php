<script>
let cart = [];
const menuCurrency = @js($currency);

function formatPrice(value){
    return Number(value).toLocaleString('en-US', {
        minimumFractionDigits: Number(value) % 1 === 0 ? 0 : {{ $priceDecimals ?? 2 }},
        maximumFractionDigits: {{ $priceDecimals ?? 2 }}
    });
}

function toggleCart(){
    document.querySelector('.cart')?.classList.toggle('show');
}

function addToCart(id, name, price){
    const existing = cart.find(item => item.id === id);

    if(existing){
        existing.quantity += 1;
    }else{
        cart.push({
            id: id,
            name: name,
            price: Number(price),
            quantity: 1
        });
    }

    renderCart();
}

function increaseItem(index){
    cart[index].quantity += 1;
    renderCart();
}

function decreaseItem(index){
    cart[index].quantity -= 1;

    if(cart[index].quantity <= 0){
        cart.splice(index, 1);
    }

    renderCart();
}

function removeItem(index){
    cart.splice(index, 1);
    renderCart();
}

function renderCart(){
    const cartItems = document.getElementById('cart-items');
    const cartTotal = document.getElementById('cart-total');
    const mobileCartTotal = document.getElementById('mobile-cart-total');
    const itemsInput = document.getElementById('items-input');

    cartItems.innerHTML = '';

    let total = 0;

    if(cart.length === 0){
        cartItems.innerHTML =
            '<div class="cart-empty">{{ __("messages.cart_empty") }}</div>';

        cartTotal.textContent = '0';

        if(mobileCartTotal){
            mobileCartTotal.textContent = '0';
        }

        itemsInput.value = '';
        return;
    }

    cart.forEach((item, index) => {
        total += item.price * item.quantity;

        const div = document.createElement('div');
        div.className = 'cart-item';

        div.innerHTML = `
            <div class="cart-item-top">
                <div>
                    <div class="cart-item-name"></div>
                    <div class="qty">{{ __("messages.qty") }}: ${item.quantity}</div>
                </div>

                <div class="cart-item-price" dir="ltr">
                    ${formatPrice(item.price * item.quantity)}
                </div>
            </div>

            <div class="cart-item-actions">
                <button type="button" class="qty-btn" onclick="decreaseItem(${index})">-</button>
                <button type="button" class="qty-btn" onclick="increaseItem(${index})">+</button>
                <button type="button" class="remove-btn" onclick="removeItem(${index})">×</button>
            </div>
        `;

        div.querySelector('.cart-item-name').textContent=item.name;
        div.querySelector('.cart-item-price').textContent=menuCurrency+' '+formatPrice(item.price*item.quantity);
        cartItems.appendChild(div);
    });

    cartTotal.textContent = formatPrice(total);

    if(mobileCartTotal){
        mobileCartTotal.textContent = formatPrice(total);
    }

    itemsInput.value = JSON.stringify(cart);
}

document.getElementById('order-form')?.addEventListener('submit', function(e){
    if(cart.length === 0){
        e.preventDefault();
        alert('{{ __("messages.cart_empty_alert") }}');
    }
});

function trackMenuCategory(){
    const nav = document.querySelector('.category-nav');
    if(!nav) return;

    const categories = Array.from(nav.querySelectorAll('a[href^="#category-"]'), link => ({
        link,
        section: document.getElementById(link.hash.slice(1))
    })).filter(category => category.section).reverse();
    if(!categories.length) return;

    const menu = nav.parentElement;
    let activeLink;
    let frame;
    let offset;

    function updateCategory(){
        frame = undefined;
        const nextOffset = nav.offsetHeight + (parseFloat(getComputedStyle(nav).top) || 0) + 8;
        if(offset !== nextOffset){
            offset = nextOffset;
            menu.style.setProperty('--category-scroll-offset', `${offset}px`);
        }

        const page = document.scrollingElement;
        const atBottom = page.scrollTop > 0 && page.scrollHeight - page.clientHeight - page.scrollTop <= 2;
        const category = atBottom ? categories[0] :
            categories.find(({section}) => section.getBoundingClientRect().top <= offset + 2) ?? categories[categories.length - 1];

        if(activeLink === category.link) return;
        activeLink?.removeAttribute('aria-current');
        activeLink = category.link;
        activeLink.setAttribute('aria-current', 'location');

        if(nav.scrollWidth > nav.clientWidth){
            const bar = nav.getBoundingClientRect();
            const tab = activeLink.getBoundingClientRect();
            if(tab.left < bar.left || tab.right > bar.right){
                nav.scrollBy({left: (tab.left + tab.right - bar.left - bar.right) / 2});
            }
        }
    }

    function scheduleUpdate(){
        if(frame === undefined) frame = requestAnimationFrame(updateCategory);
    }

    updateCategory();
    window.addEventListener('scroll', scheduleUpdate, {passive: true});
    window.addEventListener('resize', scheduleUpdate);
    const observer = new ResizeObserver(scheduleUpdate);
    observer.observe(nav);
    observer.observe(menu);
}

trackMenuCategory();
</script>
