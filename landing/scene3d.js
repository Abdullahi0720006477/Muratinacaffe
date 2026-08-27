/* ==========================================================================
   Muratina Café & Lounge — Three.js 3D Background Engine
   ========================================================================== */

(function init3DScene() {
  const canvas = document.getElementById('webgl-canvas');
  if (!canvas || typeof THREE === 'undefined') return;

  // 1. Scene, Camera, Renderer
  const scene = new THREE.Scene();

  const camera = new THREE.PerspectiveCamera(
    60,
    window.innerWidth / window.innerHeight,
    0.1,
    1000
  );
  camera.position.z = 8;

  const renderer = new THREE.WebGLRenderer({
    canvas: canvas,
    alpha: true,
    antialias: true
  });
  renderer.setSize(window.innerWidth, window.innerHeight);
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

  // 2. Add Floating Particle Cloud
  const particleCount = 700;
  const geometry = new THREE.BufferGeometry();
  const positions = new Float32Array(particleCount * 3);
  const colors = new Float32Array(particleCount * 3);

  const color1 = new THREE.Color(0x6366f1); // Indigo
  const color2 = new THREE.Color(0xec4899); // Pink
  const color3 = new THREE.Color(0x06b6d4); // Cyan

  for (let i = 0; i < particleCount * 3; i += 3) {
    positions[i] = (Math.random() - 0.5) * 20;
    positions[i + 1] = (Math.random() - 0.5) * 20;
    positions[i + 2] = (Math.random() - 0.5) * 20;

    // Mixed colors
    const rand = Math.random();
    const mixedColor = rand < 0.33 ? color1 : (rand < 0.66 ? color2 : color3);
    colors[i] = mixedColor.r;
    colors[i + 1] = mixedColor.g;
    colors[i + 2] = mixedColor.b;
  }

  geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
  geometry.setAttribute('color', new THREE.BufferAttribute(colors, 3));

  const particleMaterial = new THREE.PointsMaterial({
    size: 0.08,
    vertexColors: true,
    transparent: true,
    opacity: 0.7,
    blending: THREE.AdditiveBlending
  });

  const particleSystem = new THREE.Points(geometry, particleMaterial);
  scene.add(particleSystem);

  // 3. Floating Geometric Wireframe Ring (TorusKnot)
  const torusGeometry = new THREE.TorusKnotGeometry(1.8, 0.45, 120, 16);
  const torusMaterial = new THREE.MeshPhysicalMaterial({
    color: 0x6366f1,
    emissive: 0xec4899,
    emissiveIntensity: 0.15,
    wireframe: true,
    transparent: true,
    opacity: 0.25
  });
  const torusMesh = new THREE.Mesh(torusGeometry, torusMaterial);
  torusMesh.position.set(3, 0, -2);
  scene.add(torusMesh);

  // 4. Lighting
  const ambientLight = new THREE.AmbientLight(0xffffff, 0.6);
  scene.add(ambientLight);

  const pointLight = new THREE.PointLight(0xec4899, 2, 20);
  pointLight.position.set(5, 5, 5);
  scene.add(pointLight);

  // 5. Interaction Variables
  let mouseX = 0;
  let mouseY = 0;
  let targetX = 0;
  let targetY = 0;

  window.addEventListener('mousemove', (e) => {
    mouseX = (e.clientX / window.innerWidth - 0.5) * 2;
    mouseY = (e.clientY / window.innerHeight - 0.5) * 2;
  });

  // 6. Animation Loop
  const clock = new THREE.Clock();

  function animate() {
    requestAnimationFrame(animate);

    const elapsedTime = clock.getElapsedTime();

    // Smooth lerp mouse tracking
    targetX += (mouseX - targetX) * 0.05;
    targetY += (mouseY - targetY) * 0.05;

    // Rotate particle system slowly
    particleSystem.rotation.y = elapsedTime * 0.04 + targetX * 0.5;
    particleSystem.rotation.x = elapsedTime * 0.02 + targetY * 0.5;

    // Float torus mesh
    torusMesh.rotation.x = elapsedTime * 0.2 + targetY;
    torusMesh.rotation.y = elapsedTime * 0.3 + targetX;
    torusMesh.position.y = Math.sin(elapsedTime * 0.8) * 0.3;

    // Render
    renderer.render(scene, camera);
  }

  animate();

  // 7. Handle Window Resize
  window.addEventListener('resize', () => {
    camera.aspect = window.innerWidth / window.innerHeight;
    camera.updateProjectionMatrix();
    renderer.setSize(window.innerWidth, window.innerHeight);
  });
})();
