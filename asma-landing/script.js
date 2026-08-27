import * as THREE from "https://unpkg.com/three@0.165.0/build/three.module.js";

const canvas = document.querySelector("#asmaStage");
const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(42, window.innerWidth / window.innerHeight, 0.1, 100);
camera.position.set(0, 0, 8);

const group = new THREE.Group();
scene.add(group);

const keyLight = new THREE.DirectionalLight(0xffffff, 3.2);
keyLight.position.set(3, 4, 5);
scene.add(keyLight);
scene.add(new THREE.AmbientLight(0xffe7c8, 1.15));

const materials = {
  pink: new THREE.MeshStandardMaterial({ color: 0xff4f88, roughness: 0.28, metalness: 0.42 }),
  gold: new THREE.MeshStandardMaterial({ color: 0xffd166, roughness: 0.24, metalness: 0.55 }),
  teal: new THREE.MeshStandardMaterial({ color: 0x4ee7cf, roughness: 0.3, metalness: 0.38 }),
  cream: new THREE.MeshStandardMaterial({ color: 0xfffaf2, roughness: 0.32, metalness: 0.18 })
};

const mainShape = new THREE.Mesh(
  new THREE.TorusKnotGeometry(1.35, 0.38, 170, 18),
  materials.pink
);
mainShape.position.set(2.6, 0.05, -0.7);
group.add(mainShape);

const crown = new THREE.Group();
const crownBase = new THREE.Mesh(new THREE.CylinderGeometry(0.62, 0.78, 0.32, 5), materials.gold);
crownBase.rotation.y = Math.PI / 5;
crown.add(crownBase);

for (let index = 0; index < 5; index += 1) {
  const spike = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.72, 5), materials.gold);
  const angle = (index / 5) * Math.PI * 2;
  spike.position.set(Math.cos(angle) * 0.48, 0.48, Math.sin(angle) * 0.48);
  crown.add(spike);
}

crown.position.set(2.6, 1.88, -0.7);
crown.rotation.set(-0.22, 0.1, 0.18);
group.add(crown);

const orbiters = [];
const geometrySet = [
  new THREE.IcosahedronGeometry(0.34, 1),
  new THREE.SphereGeometry(0.25, 24, 24),
  new THREE.BoxGeometry(0.44, 0.44, 0.44),
  new THREE.OctahedronGeometry(0.32, 0)
];
const materialSet = [materials.gold, materials.teal, materials.cream, materials.pink];

for (let index = 0; index < 18; index += 1) {
  const mesh = new THREE.Mesh(geometrySet[index % geometrySet.length], materialSet[index % materialSet.length]);
  const radius = 2.1 + (index % 5) * 0.32;
  const speed = 0.32 + (index % 4) * 0.08;
  const offset = index * 0.83;
  orbiters.push({ mesh, radius, speed, offset });
  group.add(mesh);
}

let pointerX = 0;
let pointerY = 0;

window.addEventListener("pointermove", (event) => {
  pointerX = (event.clientX / window.innerWidth - 0.5) * 2;
  pointerY = (event.clientY / window.innerHeight - 0.5) * 2;
});

function resize() {
  const width = window.innerWidth;
  const height = window.innerHeight;
  renderer.setSize(width, height, false);
  camera.aspect = width / height;
  camera.updateProjectionMatrix();
  group.position.x = width < 560 ? 0.35 : width < 880 ? 1.1 : 0.9;
  group.position.y = width < 560 ? 1.14 : 0;
  group.scale.setScalar(width < 560 ? 0.46 : width < 880 ? 0.82 : 1);
}

window.addEventListener("resize", resize);
resize();

const clock = new THREE.Clock();

function animate() {
  const time = clock.getElapsedTime();
  mainShape.rotation.x = time * 0.32 + pointerY * 0.2;
  mainShape.rotation.y = time * 0.48 + pointerX * 0.28;
  crown.rotation.y = Math.sin(time * 0.8) * 0.18 + pointerX * 0.2;
  crown.position.y = 1.88 + Math.sin(time * 1.2) * 0.08;

  orbiters.forEach((orbiter, index) => {
    const angle = time * orbiter.speed + orbiter.offset;
    orbiter.mesh.position.set(
      2.6 + Math.cos(angle) * orbiter.radius,
      Math.sin(angle * 1.24) * (1.1 + (index % 3) * 0.18),
      -0.7 + Math.sin(angle) * orbiter.radius * 0.45
    );
    orbiter.mesh.rotation.x += 0.01 + index * 0.0007;
    orbiter.mesh.rotation.y += 0.014;
  });

  group.rotation.y = pointerX * 0.08;
  group.rotation.x = -pointerY * 0.05;
  renderer.render(scene, camera);
  requestAnimationFrame(animate);
}

animate();

const observer = new IntersectionObserver((entries) => {
  entries.forEach((entry) => {
    if (entry.isIntersecting) {
      entry.target.classList.add("visible");
    }
  });
}, { threshold: 0.18 });

document.querySelectorAll(".reveal").forEach((element) => observer.observe(element));

const confettiButton = document.querySelector("#confettiButton");
const confettiColors = ["#ff4f88", "#ffd166", "#4ee7cf", "#fffaf2"];

confettiButton.addEventListener("click", () => {
  for (let index = 0; index < 64; index += 1) {
    const piece = document.createElement("span");
    piece.className = "confetti";
    piece.style.left = `${Math.random() * 100}vw`;
    piece.style.background = confettiColors[index % confettiColors.length];
    piece.style.setProperty("--drift", `${(Math.random() - 0.5) * 220}px`);
    piece.style.animationDelay = `${Math.random() * 180}ms`;
    document.body.appendChild(piece);
    window.setTimeout(() => piece.remove(), 1500);
  }
});
