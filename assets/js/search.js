(() => {
    const currentUrl = new URL(window.location.href);
    if (currentUrl.searchParams.get("_auto_search") === "1") {
        currentUrl.searchParams.delete("_auto_search");
        window.history.replaceState(
            window.history.state,
            "",
            `${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}`,
        );
        const searchInput = document.querySelector("[data-auto-search]");
        if (searchInput) {
            searchInput.focus({ preventScroll: true });
            const cursorPosition = searchInput.value.length;
            searchInput.setSelectionRange(cursorPosition, cursorPosition);
        }
    }

    document.querySelectorAll("[data-auto-search]").forEach((input) => {
        const form = input.form;
        if (!form) return;

        let timer;
        const submittedQuery = input.value.trim();
        const clearButton = form.querySelector("[data-clear-search]");
        const searchControl = input.closest(".shop-search-control");
        const updateClearButton = () => {
            if (!clearButton) return;
            clearButton.hidden = input.value.trim() === "";
            if (searchControl) {
                searchControl.classList.toggle("has-clear", !clearButton.hidden);
            }
        };
        updateClearButton();

        input.addEventListener("input", () => {
            window.clearTimeout(timer);
            const query = input.value.trim();
            const shouldSearch = Array.from(query).length >= 3;
            const shouldClear = query === "" && submittedQuery !== "";
            updateClearButton();
            if (!shouldSearch && !shouldClear) return;

            timer = window.setTimeout(() => {
                if (query !== submittedQuery) {
                    const autoSearchFlag = document.createElement("input");
                    autoSearchFlag.type = "hidden";
                    autoSearchFlag.name = "_auto_search";
                    autoSearchFlag.value = "1";
                    form.append(autoSearchFlag);
                    form.requestSubmit();
                }
            }, 500);
        });

        clearButton?.addEventListener("click", () => {
            window.clearTimeout(timer);
            input.value = "";
            updateClearButton();
            form.querySelectorAll('input[name="_auto_search"]').forEach((flag) => flag.remove());
            form.requestSubmit();
        });
    });
})();
