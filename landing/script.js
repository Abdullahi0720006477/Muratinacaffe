/* ==========================================================================
   Muratina Café & Lounge — Main Motion & Interaction Controller
   ========================================================================== */

document.addEventListener('DOMContentLoaded', () => {

  /* ------------------------------------------------------------------------
     1. Custom Follower Cursor Physics
     ------------------------------------------------------------------------ */
  const cursorDot = document.getElementById('cursorDot');
  const cursorCircle = document.getElementById('cursorCircle');

  let mouseX = 0, mouseY = 0;
  let circleX = 0, circleY = 0;

  window.addEventListener('mousemove', (e) => {
    mouseX = e.clientX;
    mouseY = e.clientY;

    if (cursorDot) {
      cursorDot.style.left = `${mouseX}px`;
      cursorDot.style.top = `${mouseY}px`;
    }
  });

  function renderCursor() {
    circleX += (mouseX - circleX) * 0.15;
    circleY += (mouseY - circleY) * 0.15;

    if (cursorCircle) {
      cursorCircle.style.left = `${circleX}px`;
      cursorCircle.style.top = `${circleY}px`;
    }
    requestAnimationFrame(renderCursor);
  }
  renderCursor();

  // Magnetic hover targets
  const magneticTargets = document.querySelectorAll('.magnetic-target');
  magneticTargets.forEach((target) => {
    target.addEventListener('mouseenter', () => {
      document.body.classList.add('cursor-hover');
    });
    target.addEventListener('mouseleave', () => {
      document.body.classList.remove('cursor-hover');
      target.style.transform = 'translate(0px, 0px)';
    });

    target.addEventListener('mousemove', (e) => {
      const rect = target.getBoundingClientRect();
      const relX = e.clientX - rect.left - rect.width / 2;
      const relY = e.clientY - rect.top - rect.height / 2;
      target.style.transform = `translate(${relX * 0.2}px, ${relY * 0.2}px)`;
    });
  });

  /* ------------------------------------------------------------------------
     2. Navbar Scroll Effect & Mobile Toggle
     ------------------------------------------------------------------------ */
  const navbar = document.getElementById('navbar');
  window.addEventListener('scroll', () => {
    if (window.scrollY > 50) {
      navbar.classList.add('scrolled');
    } else {
      navbar.classList.remove('scrolled');
    }
  });

  /* ------------------------------------------------------------------------
     3. GSAP ScrollTrigger Animations & Counter Increments
     ------------------------------------------------------------------------ */
  if (typeof gsap !== 'undefined' && typeof ScrollTrigger !== 'undefined') {
    gsap.registerPlugin(ScrollTrigger);

    // Fade reveal elements
    gsap.utils.toArray('.reveal-fade').forEach((el) => {
      gsap.from(el, {
        y: 40,
        opacity: 0,
        duration: 1,
        ease: 'power3.out',
        scrollTrigger: {
          trigger: el,
          start: 'top 85%'
        }
      });
    });

    // Stats Number Increment
    const statCards = document.querySelectorAll('.stat-number');
    statCards.forEach((stat) => {
      const targetVal = parseFloat(stat.getAttribute('data-target'));
      gsap.to(stat, {
        innerText: targetVal,
        duration: 2.5,
        ease: 'power2.out',
        snap: { innerText: targetVal % 1 === 0 ? 1 : 0.1 },
        scrollTrigger: {
          trigger: stat,
          start: 'top 85%'
        }
      });
    });
  }

  /* ------------------------------------------------------------------------
     4. 3D Tilt Card Effect
     ------------------------------------------------------------------------ */
  const tiltCards = document.querySelectorAll('.tilt-card');
  tiltCards.forEach((card) => {
    card.addEventListener('mousemove', (e) => {
      const rect = card.getBoundingClientRect();
      const x = e.clientX - rect.left;
      const y = e.clientY - rect.top;

      const centerX = rect.width / 2;
      const centerY = rect.height / 2;

      const rotateX = ((y - centerY) / centerY) * -12;
      const rotateY = ((x - centerX) / centerX) * 12;

      card.style.transform = `perspective(1000px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) scale3d(1.02, 1.02, 1.02)`;
    });

    card.addEventListener('mouseleave', () => {
      card.style.transform = 'perspective(1000px) rotateX(0deg) rotateY(0deg) scale3d(1, 1, 1)';
    });
  });

  /* ------------------------------------------------------------------------
     5. Menu Category Tab Filtering
     ------------------------------------------------------------------------ */
  const tabBtns = document.querySelectorAll('.tab-btn');
  const menuCards = document.querySelectorAll('.menu-card');

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      tabBtns.forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');

      const filter = btn.getAttribute('data-filter');

      menuCards.forEach((card) => {
        const category = card.getAttribute('data-category');
        if (filter === 'all' || category === filter) {
          card.style.display = 'flex';
          card.style.opacity = '1';
          card.style.transform = 'scale(1)';
        } else {
          card.style.opacity = '0';
          card.style.transform = 'scale(0.9)';
          setTimeout(() => {
            if (!card.classList.contains('active')) {
              card.style.display = 'none';
            }
          }, 300);
        }
      });
    });
  });

  /* ------------------------------------------------------------------------
     6. Quick Cart Drawer Logic
     ------------------------------------------------------------------------ */
  const cartBackdrop = document.getElementById('cartBackdrop');
  const cartDrawer = document.getElementById('cartDrawer');
  const cartClose = document.getElementById('cartClose');
  const cartItemsList = document.getElementById('cartItemsList');
  const cartTotal = document.getElementById('cartTotal');

  let cart = [];

  function updateCartUI() {
    if (cart.length === 0) {
      cartItemsList.innerHTML = '<div class="empty-cart-msg">Your cart is empty. Add something delicious!</div>';
      cartTotal.textContent = '$0.00';
      return;
    }

    let total = 0;
    cartItemsList.innerHTML = '';
    cart.forEach((item, index) => {
      total += item.price;
      const itemEl = document.createElement('div');
      itemEl.className = 'cart-item';
      itemEl.innerHTML = `
        <div class="cart-item-title">${item.name}</div>
        <div class="cart-item-price">$${item.price.toFixed(2)}</div>
      `;
      cartItemsList.appendChild(itemEl);
    });

    cartTotal.textContent = `$${total.toFixed(2)}`;
  }

  function openCart() {
    cartBackdrop.classList.add('active');
    cartDrawer.classList.add('active');
  }

  function closeCart() {
    cartBackdrop.classList.remove('active');
    cartDrawer.classList.remove('active');
  }

  if (cartClose) cartClose.addEventListener('click', closeCart);
  if (cartBackdrop) cartBackdrop.addEventListener('click', closeCart);

  const addBtns = document.querySelectorAll('.add-to-cart');
  addBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const name = btn.getAttribute('data-name');
      const price = parseFloat(btn.getAttribute('data-price'));
      cart.push({ name, price });
      updateCartUI();
      openCart();
    });
  });

  /* ------------------------------------------------------------------------
     7. Ambient Audio Synthesizer / Soundscape Simulation
     ------------------------------------------------------------------------ */
  const audioToggleBtn = document.getElementById('audioToggleBtn');
  const audioIcon = document.getElementById('audioIcon');
  const audioText = document.getElementById('audioText');
  const equalizer = document.getElementById('equalizer');

  let isAudioPlaying = false;
  let audioCtx = null;
  let osc = null;

  if (audioToggleBtn) {
    audioToggleBtn.addEventListener('click', () => {
      isAudioPlaying = !isAudioPlaying;

      if (isAudioPlaying) {
        audioIcon.className = 'fa-solid fa-volume-xmark';
        audioText.textContent = 'Pause Ambient Sound';
        equalizer.classList.add('playing');

        // Web Audio API ambient tone simulation
        try {
          const AudioContext = window.AudioContext || window.webkitAudioContext;
          audioCtx = new AudioContext();
          osc = audioCtx.createOscillator();
          const gain = audioCtx.createGain();
          
          osc.type = 'sine';
          osc.frequency.setValueAtTime(220, audioCtx.currentTime); // Soft A3 tone
          gain.gain.setValueAtTime(0.05, audioCtx.currentTime); // Very quiet ambient background

          osc.connect(gain);
          gain.connect(audioCtx.destination);
          osc.start();
        } catch (e) {
          console.log('Web Audio disabled or unsupported');
        }
      } else {
        audioIcon.className = 'fa-solid fa-volume-high';
        audioText.textContent = 'Play Ambient Sound';
        equalizer.classList.remove('playing');

        if (osc) {
          osc.stop();
          osc.disconnect();
        }
        if (audioCtx) {
          audioCtx.close();
        }
      }
    });
  }

  /* ------------------------------------------------------------------------
     8. Footer Live Clock
     ------------------------------------------------------------------------ */
  const liveClock = document.getElementById('liveClock');
  function updateClock() {
    if (!liveClock) return;
    const now = new Date();
    liveClock.textContent = now.toLocaleTimeString();
  }
  setInterval(updateClock, 1000);
  updateClock();

});
