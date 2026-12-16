
/* ==============================
   SHOP - SIZE SELECTION
============================== */

document.addEventListener("DOMContentLoaded", function () {

    document.querySelectorAll('.size-option').forEach(function(button) {

        button.addEventListener('click', function() {

            const card = this.closest('.product-card');

            card.querySelectorAll('.size-option').forEach(function(option) {
                option.classList.remove('selected');
            });

            this.classList.add('selected');

        });

    });


    /* ==============================
       SHOP - COLOUR SELECTION
    ============================== */

    document.querySelectorAll('.colour-option').forEach(function(button) {

        button.addEventListener('click', function() {

            const card = this.closest('.product-card');

            card.querySelectorAll('.colour-option').forEach(function(option) {
                option.classList.remove('selected');
            });

            this.classList.add('selected');

            const imageName = this.dataset.image;

            if (imageName) {
                const productImage = card.querySelector('.product-image img');

                if (productImage) {
                    productImage.src = 'images/' + imageName;
                }
            }

        });

    });


    /* ==============================
       LOGIN - SHOW/HIDE PASSWORD
    ============================== */

    const passwordInput = document.getElementById("password");
    const togglePassword = document.getElementById("togglePassword");
    const loginForm = document.getElementById("loginForm");

    if (togglePassword && passwordInput) {

        togglePassword.addEventListener("click", function() {

            const eyeIcon = togglePassword.querySelector("i");

            if (passwordInput.type === "password") {

                passwordInput.type = "text";
                eyeIcon.className = "fa-regular fa-eye";
                togglePassword.setAttribute("aria-label", "Hide password");

            } else {

                passwordInput.type = "password";
                eyeIcon.className = "fa-regular fa-eye-slash";
                togglePassword.setAttribute("aria-label", "Show password");

            }

        });

    }


    /* ==============================
       LOGIN - FORM VALIDATION
    ============================== */

    if (loginForm) {

        loginForm.addEventListener("submit", function(event) {

            const email = document.getElementById("email").value.trim();

            if (!email || !passwordInput.value) {
                event.preventDefault();
                alert("Please enter your email and password.");
            }

        });

        loginForm.reset();
    }


    /* ==============================
       REGISTRATION - SHOW/HIDE PASSWORD
    ============================== */

    const registerButtons = document.querySelectorAll(".register-toggle");

    registerButtons.forEach(function(button) {

        button.addEventListener("click", function(event) {

            event.preventDefault();

            const targetId = button.getAttribute("data-target");
            const passwordField = document.getElementById(targetId);
            const eyeIcon = button.querySelector("i");

            if (!passwordField || !eyeIcon) {
                return;
            }

            if (passwordField.type === "password") {

                passwordField.type = "text";
                eyeIcon.className = "fa-regular fa-eye";
                button.setAttribute("aria-label", "Hide password");

            } else {

                passwordField.type = "password";
                eyeIcon.className = "fa-regular fa-eye-slash";
                button.setAttribute("aria-label", "Show password");

            }

        });

    });


    /* ==============================
       REGISTRATION - CONFIRM PASSWORD
    ============================== */

    const registerForm = document.getElementById("registerForm");

    if (registerForm) {

        registerForm.addEventListener("submit", function(event) {

            const password = document.getElementById("password").value;
            const confirmPassword = document.getElementById("confirmPassword").value;

            if (password !== confirmPassword) {
                event.preventDefault();
                alert("Passwords do not match.");
            }

        });

    }

});


/* ==============================
   SHOP - ADD TO CART
============================== */

function addToCart(button) {

    const card = button.closest('.product-card');

    const productId = button.dataset.productId;

    const sizeButton = card.querySelector('.size-option.selected');
    const colourButton = card.querySelector('.colour-option.selected');

    const sizeOptions = card.querySelectorAll('.size-option');
    const colourOptions = card.querySelectorAll('.colour-option');

    let selectedSize = '';
    let selectedColour = '';

    if (sizeOptions.length > 0) {
    const oneSizeOption = Array.from(sizeOptions).find(function(option) {
        return option.dataset.size.toLowerCase() === 'one size';
    });

    if (oneSizeOption) {
        selectedSize = 'One Size';
    } else {
        if (!sizeButton) {
            alert('Please select a size first.');
            return;
        }

        selectedSize = sizeButton.dataset.size;
    }
} else {
    selectedSize = 'One Size';
}

    if (colourOptions.length > 0) {

        if (!colourButton) {
            alert('Please select a colour first.');
            return;
        }

        selectedColour = colourButton.dataset.colour;
    }

    button.disabled = true;
    button.textContent = 'Adding...';

    const formData = new FormData();

    formData.append('action', 'add');
    formData.append('product_id', productId);
    formData.append('size', selectedSize);
    formData.append('colour', selectedColour);

    fetch('cart.php', {
        method: 'POST',
        body: formData
    })

    .then(response => response.json())

    .then(data => {

        if (data.success) {

            alert(data.message);

        } else {

            alert(data.message || 'Unable to add this product.');

        }

    })

    .catch(error => {

        console.error('Cart error:', error);
        alert('Something went wrong. Please try again.');

    })

    .finally(() => {

        button.disabled = false;
        button.textContent = 'Add to Cart';

    });

}
