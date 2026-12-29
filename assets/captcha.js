// The bot check on forms anyone can send. It asks the browser for some work instead of showing a puzzle.
import './altcha-3.9.2/altcha.js';

globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () => new Worker(new URL('./altcha-3.9.2/worker.js', import.meta.url)));
