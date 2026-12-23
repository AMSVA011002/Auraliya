(() => {
    const imageInput = document.getElementById('profile-image');
    const imagePreview = document.getElementById('profile-image-preview');
    const placeholder = document.getElementById('profile-image-placeholder');
    const removeCheckbox = document.getElementById('remove-profile-image');

    if (!imageInput || !imagePreview || !placeholder) {
        return;
    }

    const initialImage = imagePreview.src;
    const hasInitialImage = !imagePreview.hidden;
    let previewUrl = null;

    const restorePreview = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
        if (removeCheckbox && removeCheckbox.checked) {
            imagePreview.hidden = true;
            placeholder.hidden = false;
        } else {
            imagePreview.src = initialImage;
            imagePreview.hidden = !hasInitialImage;
            placeholder.hidden = hasInitialImage;
        }
    };

    imageInput.addEventListener('change', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
        const file = imageInput.files && imageInput.files[0];
        if (file) {
            if (removeCheckbox) {
                removeCheckbox.checked = false;
            }
            previewUrl = URL.createObjectURL(file);
            imagePreview.src = previewUrl;
            imagePreview.hidden = false;
            placeholder.hidden = true;
        } else {
            restorePreview();
        }
    });

    if (removeCheckbox) {
        removeCheckbox.addEventListener('change', () => {
            if (removeCheckbox.checked) {
                imageInput.value = '';
            }
            restorePreview();
        });
    }
})();
