(() => {
    const nameInput = document.getElementById('name');
    const skuInput = document.getElementById('sku');
    const imageInput = document.getElementById('image-upload');
    const artworkSelect = document.getElementById('image-artwork');
    const imagePreview = document.getElementById('image-preview');
    const uploadPreviews = document.getElementById('uploaded-image-previews');
    const selectionStatus = document.getElementById('image-selection-status');
    const clearSelectionButton = document.getElementById('clear-image-selection');

    if (nameInput && skuInput && skuInput.dataset.autoGenerate === 'true') {
        const existingSkus = new Set(JSON.parse(skuInput.dataset.existingSkus || '[]').map((sku) => sku.toUpperCase()));
        const updateSku = () => {
            const slug = nameInput.value.trim().toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-|-$/g, '');
            const base = `SKU-${(slug || 'PRODUCT').slice(0, 60)}`;
            for (let suffix = 1; ; suffix += 1) {
                const suffixText = suffix === 1 ? '' : `-${suffix}`;
                const candidate = `${base.slice(0, 64 - suffixText.length)}${suffixText}`;
                if (!existingSkus.has(candidate)) {
                    skuInput.value = candidate;
                    break;
                }
            }
        };
        nameInput.addEventListener('input', updateSku);
    }

    if (imageInput && imagePreview && uploadPreviews) {
        const defaultImage = imagePreview.src;
        const previewUrls = [];

        const clearPreviews = () => {
            previewUrls.forEach((url) => URL.revokeObjectURL(url));
            previewUrls.length = 0;
            while (uploadPreviews.firstChild) {
                uploadPreviews.removeChild(uploadPreviews.firstChild);
            }
        };

        const restoreImage = () => {
            imagePreview.src = artworkSelect && artworkSelect.value ? `../${artworkSelect.value}` : defaultImage;
        };

        const renderSelectedImages = () => {
            clearPreviews();
            const files = Array.from(imageInput.files || []);
            const maximum = Number(imageInput.dataset.maxFiles || 0);

            if (files.length > maximum) {
                imageInput.value = '';
                if (selectionStatus) {
                    selectionStatus.textContent = `Choose no more than ${maximum} image${maximum === 1 ? '' : 's'} for this product.`;
                }
                if (clearSelectionButton) {
                    clearSelectionButton.hidden = true;
                }
                restoreImage();
                return;
            }

            if (files.length === 0) {
                if (selectionStatus) {
                    selectionStatus.textContent = '';
                }
                if (clearSelectionButton) {
                    clearSelectionButton.hidden = true;
                }
                restoreImage();
                return;
            }

            files.forEach((file, index) => {
                const url = URL.createObjectURL(file);
                previewUrls.push(url);

                const card = document.createElement('article');
                card.className = 'admin-upload-preview-card';
                const image = document.createElement('img');
                image.src = url;
                image.alt = '';
                image.className = 'admin-upload-preview-image';

                const fileName = document.createElement('span');
                fileName.className = 'admin-upload-preview-name';
                fileName.textContent = file.name;

                const coverChoice = document.createElement('label');
                coverChoice.className = 'admin-upload-cover-choice';
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'cover_image';
                radio.value = String(index);
                radio.checked = index === 0;
                radio.setAttribute('aria-label', `Set ${file.name} as the cover image`);
                const checkmark = document.createElement('span');
                checkmark.className = 'admin-upload-cover-check';
                checkmark.setAttribute('aria-hidden', 'true');
                checkmark.textContent = '✓';
                const labelText = document.createElement('span');
                labelText.textContent = 'Use as cover';
                coverChoice.append(radio, checkmark, labelText);
                radio.addEventListener('change', () => {
                    if (radio.checked) {
                        imagePreview.src = url;
                    }
                });

                card.append(image, fileName, coverChoice);
                uploadPreviews.appendChild(card);
            });

            imagePreview.src = previewUrls[0];
            if (selectionStatus) {
                selectionStatus.textContent = `${files.length} image${files.length === 1 ? '' : 's'} selected. Tick one image to use it as the cover.`;
            }
            if (clearSelectionButton) {
                clearSelectionButton.hidden = false;
            }
        };

        imageInput.addEventListener('change', renderSelectedImages);

        if (clearSelectionButton) {
            clearSelectionButton.addEventListener('click', () => {
                imageInput.value = '';
                renderSelectedImages();
            });
        }

        if (artworkSelect) {
            artworkSelect.addEventListener('change', () => {
                if (!imageInput.files || imageInput.files.length === 0) {
                    imagePreview.src = `../${artworkSelect.value}`;
                }
            });
        }
    }
})();
