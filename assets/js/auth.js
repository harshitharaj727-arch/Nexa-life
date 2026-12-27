async function submitAuth(form, action) {
  const error = document.querySelector('#error');
  const data = new FormData(form);
  data.set('action', action);
  error.hidden = true;
  try {
    const response = await fetch('/nexalife/api.php', { method: 'POST', body: data, credentials: 'same-origin' });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Request failed.');
    window.location.href = result.redirect;
  } catch (e) {
    error.textContent = e.message;
    error.hidden = false;
  }
}

document.querySelector('#login-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  submitAuth(event.currentTarget, 'login');
});

document.querySelector('#register-form')?.addEventListener('submit', (event) => {
  event.preventDefault();
  submitAuth(event.currentTarget, 'register');
});
