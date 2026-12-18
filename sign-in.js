const password = document.querySelector('#auth-password');
const togglePassword = document.querySelector('.password-toggle');

togglePassword.hidden = false;
togglePassword.addEventListener('click', () => {
    const visible = password.type === 'password';
    password.type = visible ? 'text' : 'password';
    togglePassword.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
});
