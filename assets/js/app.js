(() => {
    const body = document.body;
    const csrfToken = body.dataset.csrfToken;
    let catalogue = [];
    try {
        catalogue = JSON.parse(body.dataset.products || "[]");
    } catch {
        catalogue = [];
    }

    const products = new Map(catalogue.map((product) => [
        String(product.id),
        {
            id: Number(product.id),
            name: String(product.name),
            price: Number(product.price_lkr),
            image: String(product.image_path),
            stock: Number(product.stock_quantity),
        },
    ]));
    const productCards = [...document.querySelectorAll(".product-column")];
    document.querySelectorAll(".product-card-gallery").forEach((gallery) => {
        const images = JSON.parse(gallery.dataset.galleryImages || "[]");
        const image = gallery.querySelector("[data-gallery-image]");
        const imageCount = gallery.querySelector(".product-gallery-count");
        const productName = gallery.dataset.productName || "";
        let currentIndex = 0;

        const showImage = (index) => {
            currentIndex = (index + images.length) % images.length;
            image.src = images[currentIndex];
            image.alt = currentIndex === 0 ? productName : `${productName} — view ${currentIndex + 1}`;
            imageCount.textContent = `${currentIndex + 1} / ${images.length}`;
        };

        gallery.querySelector(".product-gallery-previous").addEventListener("click", () => {
            showImage(currentIndex - 1);
        });
        gallery.querySelector(".product-gallery-next").addEventListener("click", () => {
            showImage(currentIndex + 1);
        });
    });
    const cartCount = document.getElementById("cartCount");
    const drawerCount = document.getElementById("drawerCount");
    const cartItems = document.getElementById("cartItems");
    const emptyCart = document.getElementById("emptyCart");
    const cartSummary = document.getElementById("cartSummary");
    const cartSubtotal = document.getElementById("cartSubtotal");
    const checkoutSubtotal = document.getElementById("checkoutSubtotal");
    const toast = bootstrap.Toast.getOrCreateInstance(document.getElementById("cartToast"), { delay: 2200 });
    const cartDrawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById("cartDrawer"));
    const checkoutModal = bootstrap.Modal.getOrCreateInstance(document.getElementById("checkoutModal"));
    const currency = new Intl.NumberFormat("en-LK");
    let cart = readCart();
    let openCheckoutAfterDrawer = false;

    function readCart() {
        try {
            const saved = JSON.parse(localStorage.getItem("auraliya-cart") || "[]");
            if (!Array.isArray(saved)) return [];
            return saved.flatMap((item) => {
                if (!item || !Number.isInteger(Number(item.id)) || !Number.isInteger(item.quantity) || item.quantity < 1) return [];
                const product = products.get(String(item.id));
                if (!product || product.stock < 1) return [];
                return [{ ...product, quantity: Math.min(item.quantity, 20) }];
            });
        } catch {
            return [];
        }
    }

    function money(amount) {
        return `LKR ${currency.format(amount)}`;
    }

    function renderCart() {
        const count = cart.reduce((total, item) => total + item.quantity, 0);
        const subtotal = cart.reduce((total, item) => total + item.price * item.quantity, 0);
        cartCount.textContent = String(count);
        drawerCount.textContent = `(${count})`;
        cartSubtotal.textContent = money(subtotal);
        checkoutSubtotal.textContent = money(subtotal);
        emptyCart.hidden = count > 0;
        cartSummary.hidden = count === 0;
        cartItems.replaceChildren();

        cart.forEach((item) => {
            const row = document.createElement("article");
            row.className = "cart-row";

            const image = document.createElement("img");
            image.src = item.image;
            image.alt = "";
            image.loading = "lazy";

            const details = document.createElement("div");
            const name = document.createElement("h3");
            name.textContent = item.name;
            const price = document.createElement("p");
            price.textContent = money(item.price);
            const controls = document.createElement("div");
            controls.className = "quantity-control";

            const decrease = quantityButton("−", "Decrease quantity", () => changeQuantity(item.id, -1));
            const quantity = document.createElement("span");
            quantity.textContent = String(item.quantity);
            const increase = quantityButton("+", "Increase quantity", () => changeQuantity(item.id, 1));
            const remove = document.createElement("button");
            remove.className = "remove-item";
            remove.type = "button";
            remove.textContent = "Remove";
            remove.addEventListener("click", () => {
                cart = cart.filter((entry) => entry.id !== item.id);
                saveCart();
            });
            controls.append(decrease, quantity, increase);
            details.append(name, price, controls, remove);

            const lineTotal = document.createElement("span");
            lineTotal.className = "cart-row-price";
            lineTotal.textContent = money(item.price * item.quantity);
            row.append(image, details, lineTotal);
            cartItems.append(row);
        });
    }

    function quantityButton(label, description, action) {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = label;
        button.setAttribute("aria-label", description);
        button.addEventListener("click", action);
        return button;
    }

    function changeQuantity(id, amount) {
        const item = cart.find((entry) => entry.id === id);
        if (!item) return;
        item.quantity += amount;
        if (item.quantity <= 0) cart = cart.filter((entry) => entry.id !== id);
        if (item.quantity > Math.min(20, item.stock)) item.quantity = Math.min(20, item.stock);
        saveCart();
    }

    function saveCart() {
        localStorage.setItem("auraliya-cart", JSON.stringify(cart));
        renderCart();
    }

    document.querySelectorAll(".quick-add").forEach((button) => {
        button.addEventListener("click", () => {
            const product = products.get(button.dataset.productId);
            if (!product || product.stock < 1) return;
            const existing = cart.find((item) => item.id === product.id);
            if (existing) existing.quantity = Math.min(existing.quantity + 1, product.stock, 20);
            else cart.push({ ...product, quantity: 1 });
            saveCart();
            toast.show();
        });
    });

    document.querySelectorAll(".category-pill").forEach((button) => {
        button.addEventListener("click", () => {
            document.querySelector(".category-pill.active")?.classList.remove("active");
            button.classList.add("active");
            productCards.forEach((card) => {
                card.hidden = button.dataset.filterAll === "true"
                    ? card.dataset.homeLatest !== "1"
                    : card.dataset.category !== button.dataset.filter;
            });
        });
    });

    document.getElementById("checkoutButton").addEventListener("click", () => {
        openCheckoutAfterDrawer = true;
        cartDrawer.hide();
        document.getElementById("checkoutForm").hidden = false;
        document.getElementById("orderSuccess").hidden = true;
        document.getElementById("checkoutFeedback").textContent = "";
    });

    document.getElementById("cartDrawer").addEventListener("hidden.bs.offcanvas", () => {
        if (openCheckoutAfterDrawer) {
            openCheckoutAfterDrawer = false;
            checkoutModal.show();
        }
    });

    const paymentMethod = document.getElementById("paymentMethod");
    const paymentInstructions = document.getElementById("paymentInstructions");
    if (paymentMethod && paymentInstructions) {
        paymentMethod.addEventListener("change", () => {
            paymentInstructions.textContent = paymentMethod.selectedOptions[0]?.dataset.instructions || "";
        });
    }

    const newsletterForm = document.getElementById("newsletterForm");
    if (newsletterForm) {
        newsletterForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            const form = event.currentTarget;
            const feedback = document.getElementById("newsletterFeedback");
            const button = form.querySelector("button");
            feedback.textContent = "";
            feedback.classList.remove("error");
            button.disabled = true;

            try {
                const response = await fetch("api/newsletter.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
                    body: JSON.stringify({ email: form.elements.email.value }),
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || "We couldn't subscribe you just now.");
                feedback.textContent = result.message;
                form.reset();
            } catch (error) {
                feedback.textContent = error.message || "Something went wrong. Please try again.";
                feedback.classList.add("error");
            } finally {
                button.disabled = false;
            }
        });
    }

    document.getElementById("checkoutForm").addEventListener("submit", async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const feedback = document.getElementById("checkoutFeedback");
        const submitButton = document.getElementById("placeOrderButton");
        feedback.textContent = "";
        feedback.classList.remove("error");
        submitButton.disabled = true;

        try {
            const response = await fetch("api/order.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
                body: JSON.stringify({
                    name: form.elements.name.value,
                    email: form.elements.email.value,
                    phone: form.elements.phone.value,
                    address: form.elements.address.value,
                    city: form.elements.city.value,
                    payment_method: form.elements.payment_method.value,
                    items: cart.map(({ id, quantity }) => ({ id, quantity })),
                }),
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || "We couldn't place your order just now.");
            if (result.payment?.action && result.payment?.fields) {
                const paymentForm = document.createElement("form");
                paymentForm.method = "post";
                paymentForm.action = result.payment.action;
                paymentForm.hidden = true;
                Object.entries(result.payment.fields).forEach(([name, value]) => {
                    const input = document.createElement("input");
                    input.type = "hidden";
                    input.name = name;
                    input.value = String(value);
                    paymentForm.append(input);
                });
                document.body.append(paymentForm);
                cart = [];
                saveCart();
                paymentForm.submit();
                return;
            }
            form.hidden = true;
            const successMessage = document.getElementById("orderSuccessMessage");
            successMessage.textContent = result.payment_instructions
                ? `Order #${result.order_id} is received. ${result.payment_instructions}`
                : `Order #${result.order_id} is received. We’ll be in touch shortly to confirm the details.`;
            document.getElementById("orderSuccess").hidden = false;
            cart = [];
            saveCart();
        } catch (error) {
            feedback.textContent = error.message || "Something went wrong. Please try again.";
            feedback.classList.add("error");
        } finally {
            submitButton.disabled = false;
        }
    });

    document.getElementById("checkoutModal").addEventListener("hidden.bs.modal", () => {
        if (document.getElementById("checkoutForm").hidden) {
            document.getElementById("checkoutForm").reset();
        }
    });

    const contactForm = document.getElementById("contactForm");
    if (contactForm) {
        contactForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            const feedback = document.getElementById("contactFeedback");
            const button = contactForm.querySelector('button[type="submit"]');
            feedback.textContent = "";
            feedback.classList.remove("error");
            button.disabled = true;
            try {
                const response = await fetch("api/contact.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
                    body: JSON.stringify({
                        name: contactForm.elements.name.value,
                        email: contactForm.elements.email.value,
                        subject: contactForm.elements.subject.value,
                        message: contactForm.elements.message.value,
                    }),
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || "We couldn't send your note just now.");
                feedback.textContent = result.message;
                contactForm.reset();
            } catch (error) {
                feedback.textContent = error.message || "Something went wrong. Please try again.";
                feedback.classList.add("error");
            } finally {
                button.disabled = false;
            }
        });
    }

    renderCart();
})();
