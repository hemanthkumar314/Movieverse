document.querySelectorAll('[data-password-toggle]').forEach((button) => {
  const field = document.getElementById(button.getAttribute('aria-controls'));
  if (!field) return;

  button.hidden = false;
  button.addEventListener('click', () => {
    const visible = field.type === 'password';
    field.type = visible ? 'text' : 'password';
    button.textContent = visible ? 'Hide' : 'Show';
    button.setAttribute('aria-pressed', String(visible));
  });
});

document.querySelectorAll('[data-movie-carousel]').forEach((carousel) => {
  const slides = [...carousel.querySelectorAll('[data-movie-page]')];
  const controls = carousel.querySelector('[data-movie-pager]');
  if (!controls) return;

  const count = controls.querySelector('[data-movie-count]');
  let current = 0;
  slides.forEach((slide, index) => { slide.hidden = index !== current; });
  function move(offset) {
    slides[current].hidden = true;
    current = (current + offset + slides.length) % slides.length;
    slides[current].hidden = false;
    count.textContent = `${current + 1} / ${slides.length}`;
  }

  controls.querySelector('[data-movie-prev]').addEventListener('click', () => move(-1));
  controls.querySelector('[data-movie-next]').addEventListener('click', () => move(1));
  controls.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      move(event.key === 'ArrowLeft' ? -1 : 1);
    }
  });
  controls.hidden = false;
});
