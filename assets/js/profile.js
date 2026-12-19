
document.addEventListener('DOMContentLoaded', function () {

    const apiUrl = '../api/profile.php';

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content;

    const profileMessage =
        document.getElementById('profileMessage');

    const personalInfoForm =
        document.getElementById('personalInfoForm');

    const changePasswordForm =
        document.getElementById('changePasswordForm');

    const profilePhotoForm =
        document.getElementById('profilePhotoForm');

    const profileImageInput =
        document.getElementById('profileImageInput');

    const profileImagePreview =
        document.getElementById('profileImagePreview');

    const profileDefaultIcon =
        document.getElementById('profileDefaultIcon');

    const changePhotoBtn =
        document.getElementById('changePhotoBtn');

    const selectPhotoBtn =
        document.getElementById('selectPhotoBtn');

    const uploadPhotoBtn =
        document.getElementById('uploadPhotoBtn');

    const removePhotoBtn =
        document.getElementById('removePhotoBtn');

    const saveProfileBtn =
        document.getElementById('saveProfileBtn');

    const updatePasswordBtn =
        document.getElementById('updatePasswordBtn');

    const profileDisplayName =
        document.getElementById('profileDisplayName');

    let processing = false;

    let previewUrl = null;

    let messageTimer = null;

    let savedImageUrl =
        profileImagePreview &&
        !profileImagePreview.hidden
            ? profileImagePreview.getAttribute('src')
            : null;


    // ==========================================
    // DISPLAY MESSAGE
    // ==========================================

    function showMessage(type, message) {

        if (!profileMessage) {
            return;
        }

        clearTimeout(messageTimer);

        profileMessage.hidden = false;

        profileMessage.className =
            'profile-message ' + type;

        profileMessage.textContent = message;

        profileMessage.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });

        if (type === 'success') {

            messageTimer = setTimeout(function () {

                profileMessage.hidden = true;

            }, 5000);

        }

    }


    // ==========================================
    // PROCESSING STATE
    // ==========================================

    function setProcessing(value) {

        processing = value;

        const buttons = [
            saveProfileBtn,
            updatePasswordBtn,
            changePhotoBtn,
            selectPhotoBtn,
            uploadPhotoBtn,
            removePhotoBtn
        ];

        buttons.forEach(function (button) {

            if (button) {
                button.disabled = value;
            }

        });

        if (profileImageInput) {

            profileImageInput.disabled = value;

        }

    }


    // ==========================================
    // REST API REQUEST
    // ==========================================

    async function sendRequest(method, data) {

        if (!csrfToken) {

            throw new Error(
                'Security token is missing. Refresh the page.'
            );

        }

        const options = {
            method: method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json'
            }
        };

        if (data instanceof FormData) {

            data.set('csrf_token', csrfToken);

            options.body = data;

        } else {

            options.headers['Content-Type'] =
                'application/json';

            options.body = JSON.stringify({
                ...data,
                csrf_token: csrfToken
            });

        }

        const response = await fetch(
            apiUrl,
            options
        );

        let result;

        try {

            result = await response.json();

        } catch (error) {

            throw new Error(
                'Invalid server response. Please try again.'
            );

        }

        if (
            response.status === 401 ||
            response.status === 403
        ) {

            throw new Error(
                result.message ||
                'Session expired. Refresh the page.'
            );

        }

        if (!response.ok || result.success !== true) {

            throw new Error(
                result.message ||
                'Unable to complete your request.'
            );

        }

        return result;

    }


    // ==========================================
    // RELEASE TEMPORARY IMAGE PREVIEW
    // ==========================================

    function releasePreviewUrl() {

        if (previewUrl) {

            URL.revokeObjectURL(previewUrl);

            previewUrl = null;

        }

    }


    // ==========================================
    // DISPLAY PROFILE IMAGE
    // ==========================================

    function displayProfileImage(imageUrl) {

        if (
            !profileImagePreview ||
            !profileDefaultIcon
        ) {
            return;
        }

        if (imageUrl) {

            profileImagePreview.src = imageUrl;

            profileImagePreview.hidden = false;

            profileDefaultIcon.hidden = true;

        } else {

            profileImagePreview.removeAttribute('src');

            profileImagePreview.hidden = true;

            profileDefaultIcon.hidden = false;

        }

    }


    // ==========================================
    // UPDATE PROFILE INFORMATION
    // ==========================================

    function updateProfileInformation(profile) {

        if (!profile) {
            return;
        }

        const fields = {
            fullName: profile.full_name,
            email: profile.email,
            phoneNumber: profile.phone_number,
            address: profile.address
        };

        Object.entries(fields).forEach(
            function ([id, value]) {

                const input =
                    document.getElementById(id);

                if (input) {

                    input.value = value ?? '';

                    input.defaultValue = value ?? '';

                }

            }
        );

        if (profileDisplayName) {

            profileDisplayName.textContent =
                profile.full_name;

        }


        // UPDATE TOPBAR NAME

        const topbarNames =
            document.querySelectorAll(
                '[data-profile-name]'
            );

        topbarNames.forEach(function (element) {

            element.textContent =
                profile.full_name;

        });

    }


    // ==========================================
    // UPDATE SAVED PROFILE PHOTO
    // ==========================================

    function updateSavedPhoto(profile) {

        if (!profile) {
            return;
        }

        releasePreviewUrl();

        savedImageUrl =
            profile.profile_image_url || null;

        displayProfileImage(savedImageUrl);

        if (profileImageInput) {

            profileImageInput.value = '';

        }

        if (uploadPhotoBtn) {

            uploadPhotoBtn.hidden = true;

        }

        if (removePhotoBtn) {

            removePhotoBtn.hidden = !savedImageUrl;

        }


        // UPDATE TOPBAR PROFILE IMAGE

        document.querySelectorAll(
            '[data-profile-image]'
        ).forEach(function (image) {

            if (savedImageUrl) {

                image.src = savedImageUrl;

                image.hidden = false;

            } else {

                image.removeAttribute('src');

                image.hidden = true;

            }

        });


        // UPDATE TOPBAR DEFAULT ICON

        document.querySelectorAll(
            '[data-profile-icon]'
        ).forEach(function (icon) {

            icon.hidden = Boolean(savedImageUrl);

        });

    }


    // ==========================================
    // SAVE PERSONAL INFORMATION
    // ==========================================

    if (personalInfoForm) {

        personalInfoForm.addEventListener(
            'submit',
            async function (event) {

                event.preventDefault();

                if (processing) {
                    return;
                }

                if (!personalInfoForm.checkValidity()) {

                    personalInfoForm.reportValidity();

                    return;

                }

                const formData =
                    new FormData(personalInfoForm);

                const fullName =
                    String(
                        formData.get('full_name') || ''
                    ).trim();

                const email =
                    String(
                        formData.get('email') || ''
                    ).trim();

                const phoneNumber =
                    String(
                        formData.get('phone_number') || ''
                    ).trim();

                const address =
                    String(
                        formData.get('address') || ''
                    ).trim();


                if (!fullName || !email) {

                    showMessage(
                        'error',
                        'Complete all required fields.'
                    );

                    return;

                }

                if (!/^09[0-9]{9}$/.test(phoneNumber)) {

                    showMessage(
                        'error',
                        'Enter a valid 11-digit mobile number.'
                    );

                    return;

                }

                setProcessing(true);

                showMessage(
                    'info',
                    'Saving your profile information...'
                );

                try {

                    const result = await sendRequest(
                        'PATCH',
                        {
                            action: 'update_profile',
                            full_name: fullName,
                            email: email,
                            phone_number: phoneNumber,
                            address: address
                        }
                    );

                    updateProfileInformation(
                        result.data.profile
                    );

                    showMessage(
                        'success',
                        result.message
                    );

                } catch (error) {

                    showMessage(
                        'error',
                        error.message
                    );

                } finally {

                    setProcessing(false);

                }

            }
        );

    }


    // ==========================================
    // OPEN FILE SELECTOR
    // ==========================================

    function openPhotoSelector() {

        if (
            !processing &&
            profileImageInput
        ) {

            profileImageInput.click();

        }

    }

    if (changePhotoBtn) {

        changePhotoBtn.addEventListener(
            'click',
            openPhotoSelector
        );

    }

    if (selectPhotoBtn) {

        selectPhotoBtn.addEventListener(
            'click',
            openPhotoSelector
        );

    }


    // ==========================================
    // VALIDATE AND PREVIEW PROFILE PHOTO
    // ==========================================

    if (profileImageInput) {

        profileImageInput.addEventListener(
            'change',
            function () {

                const file =
                    profileImageInput.files[0];

                if (!file) {
                    return;
                }

                releasePreviewUrl();

                const allowedTypes = [
                    'image/jpeg',
                    'image/png',
                    'image/webp'
                ];

                const maxFileSize =
                    2 * 1024 * 1024;


                function rejectPhoto(message) {

                    profileImageInput.value = '';

                    displayProfileImage(savedImageUrl);

                    if (uploadPhotoBtn) {

                        uploadPhotoBtn.hidden = true;

                    }

                    showMessage('error', message);

                }


                // VALIDATE FILE TYPE

                if (!allowedTypes.includes(file.type)) {

                    rejectPhoto(
                        'Only JPG, PNG and WEBP images are allowed.'
                    );

                    return;

                }


                // VALIDATE FILE SIZE

                if (
                    file.size <= 0 ||
                    file.size > maxFileSize
                ) {

                    rejectPhoto(
                        'Profile picture must not exceed 2 MB.'
                    );

                    return;

                }


                // CREATE IMAGE PREVIEW

                previewUrl =
                    URL.createObjectURL(file);

                displayProfileImage(previewUrl);

                if (uploadPhotoBtn) {

                    uploadPhotoBtn.hidden = false;

                }

                showMessage(
                    'info',
                    'Photo selected. Click Save Photo to upload.'
                );

            }
        );

    }


    // ==========================================
    // UPLOAD PROFILE PHOTO
    // ==========================================

    if (profilePhotoForm) {

        profilePhotoForm.addEventListener(
            'submit',
            async function (event) {

                event.preventDefault();

                if (processing) {
                    return;
                }

                if (
                    !profileImageInput ||
                    !profileImageInput.files.length
                ) {

                    showMessage(
                        'error',
                        'Please select a profile picture.'
                    );

                    return;

                }

                const formData =
                    new FormData(profilePhotoForm);

                formData.set(
                    'action',
                    'upload_photo'
                );

                setProcessing(true);

                showMessage(
                    'info',
                    'Uploading your profile picture...'
                );

                try {

                    const result = await sendRequest(
                        'POST',
                        formData
                    );

                    updateSavedPhoto(
                        result.data.profile
                    );

                    showMessage(
                        'success',
                        result.message
                    );

                } catch (error) {

                    showMessage(
                        'error',
                        error.message
                    );

                } finally {

                    setProcessing(false);

                }

            }
        );

    }


    // ==========================================
    // REMOVE PROFILE PHOTO
    // ==========================================

    if (removePhotoBtn) {

        removePhotoBtn.addEventListener(
            'click',
            async function () {

                if (processing) {
                    return;
                }

                const confirmed = window.confirm(
                    'Are you sure you want to remove your profile picture?'
                );

                if (!confirmed) {
                    return;
                }

                setProcessing(true);

                showMessage(
                    'info',
                    'Removing your profile picture...'
                );

                try {

                    const result = await sendRequest(
                        'DELETE',
                        {
                            action: 'remove_photo'
                        }
                    );

                    updateSavedPhoto(
                        result.data.profile
                    );

                    showMessage(
                        'success',
                        result.message
                    );

                } catch (error) {

                    showMessage(
                        'error',
                        error.message
                    );

                } finally {

                    setProcessing(false);

                }

            }
        );

    }


    // ==========================================
    // SHOW / HIDE PASSWORD
    // ==========================================

    const passwordToggles =
        document.querySelectorAll(
            '.profile-password-toggle'
        );

    passwordToggles.forEach(function (button) {

        button.addEventListener('click', function () {

            const targetId =
                button.dataset.target;

            const input =
                document.getElementById(targetId);

            const icon =
                button.querySelector('i');

            if (!input) {
                return;
            }

            const showPassword =
                input.type === 'password';

            input.type =
                showPassword
                    ? 'text'
                    : 'password';

            if (icon) {

                icon.classList.toggle(
                    'bi-eye',
                    !showPassword
                );

                icon.classList.toggle(
                    'bi-eye-slash',
                    showPassword
                );

            }

            button.setAttribute(
                'aria-label',
                showPassword
                    ? 'Hide password'
                    : 'Show password'
            );

        });

    });


    // ==========================================
    // RESET PASSWORD VISIBILITY
    // ==========================================

    function resetPasswordVisibility() {

        passwordToggles.forEach(function (button) {

            const input =
                document.getElementById(
                    button.dataset.target
                );

            const icon =
                button.querySelector('i');

            if (input) {

                input.type = 'password';

            }

            if (icon) {

                icon.classList.remove('bi-eye-slash');

                icon.classList.add('bi-eye');

            }

            button.setAttribute(
                'aria-label',
                'Show password'
            );

        });

    }


    // ==========================================
    // CHANGE ACCOUNT PASSWORD
    // ==========================================

    if (changePasswordForm) {

        changePasswordForm.addEventListener(
            'submit',
            async function (event) {

                event.preventDefault();

                if (processing) {
                    return;
                }

                if (!changePasswordForm.checkValidity()) {

                    changePasswordForm.reportValidity();

                    return;

                }

                const formData =
                    new FormData(changePasswordForm);

                const currentPassword =
                    String(
                        formData.get('current_password') || ''
                    );

                const newPassword =
                    String(
                        formData.get('new_password') || ''
                    );

                const confirmPassword =
                    String(
                        formData.get('confirm_password') || ''
                    );


                // VALIDATE REQUIRED FIELDS

                if (
                    !currentPassword ||
                    !newPassword ||
                    !confirmPassword
                ) {

                    showMessage(
                        'error',
                        'Complete all password fields.'
                    );

                    return;

                }


                // VALIDATE PASSWORD LENGTH

                const passwordBytes =
                    new TextEncoder()
                        .encode(newPassword).length;

                if (
                    passwordBytes < 8 ||
                    passwordBytes > 72 ||
                    newPassword.includes('\0')
                ) {

                    showMessage(
                        'error',
                        'Password must contain 8 to 72 bytes and no null characters.'
                    );

                    return;

                }


                // CHECK MATCHING PASSWORDS

                if (newPassword !== confirmPassword) {

                    showMessage(
                        'error',
                        'New passwords do not match.'
                    );

                    return;

                }


                // CHECK PASSWORD REUSE

                if (currentPassword === newPassword) {

                    showMessage(
                        'error',
                        'New password must be different from your current password.'
                    );

                    return;

                }

                setProcessing(true);

                showMessage(
                    'info',
                    'Updating your password...'
                );

                try {

                    const result = await sendRequest(
                        'PATCH',
                        {
                            action: 'change_password',
                            current_password: currentPassword,
                            new_password: newPassword,
                            confirm_password: confirmPassword
                        }
                    );

                    changePasswordForm.reset();

                    resetPasswordVisibility();

                    showMessage(
                        'success',
                        result.message
                    );

                } catch (error) {

                    showMessage(
                        'error',
                        error.message
                    );

                } finally {

                    setProcessing(false);

                }

            }
        );

    }


    // RELEASE TEMPORARY PREVIEW ON PAGE EXIT

    window.addEventListener(
        'pagehide',
        releasePreviewUrl
    );

});
