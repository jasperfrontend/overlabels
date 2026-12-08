/**
 * The card page at /ducks/minted/<n> (Part D, E5): reads the card the server
 * put in #duck-card-data and mounts it on #duck-card. The card itself is
 * mountCard(), which the Overlabels extension panel mounts too (XP6).
 */
import { type CardData, mountCard } from './mountCard';

function readCard(): CardData | null {
  const el = document.getElementById('duck-card-data');
  try {
    return el ? (JSON.parse(el.textContent ?? '') as CardData) : null;
  } catch {
    return null;
  }
}

const canvas = document.getElementById('duck-card');
const data = readCard();
if (canvas instanceof HTMLCanvasElement && data) mountCard(canvas, data);
