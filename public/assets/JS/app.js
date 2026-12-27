import {initRaidRoom} from './raid-room.js?selection=modal';
import {initCountdown} from './countdown.js';
import {initLive} from './live.js?v=dialog';
import {initToast} from './toast.js';
import {initPlacement} from './placement.js';
import {initConfirm} from './confirm.js';
import {initForms} from './forms.js?rev=0cf0b44a4d55';
const state={refreshNow:null,picked:null,dragging:false};
const tick=initCountdown(state);
initLive(state,tick);
const say=initToast();
const placement=initPlacement(state,say);
initForms(placement,initConfirm);

initRaidRoom(state,say);

import {initWarArrival} from './war-arrival.js';
initWarArrival();

const officialEmblem = '[data-class-emblem]';
function fallbackEmblem(img) {
  img.removeAttribute('data-class-emblem');
  img.src = 'assets/favicon.svg';
}
document.addEventListener('error', event => {
  if (event.target instanceof HTMLImageElement && event.target.matches(officialEmblem)) fallbackEmblem(event.target);
}, true);
document.querySelectorAll(officialEmblem).forEach(img => {
  if (img.complete && !img.naturalWidth) fallbackEmblem(img);
});
