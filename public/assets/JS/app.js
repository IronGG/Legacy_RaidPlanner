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

// Emblème officiel introuvable (site d'Aion indisponible ou classe renommée) : on le masque et l'icône locale reste visible,
// sans cadre d'image cassée. Capture : les erreurs d'image ne remontent pas, et les salles rechargent leur HTML.
const hideEmblem=img=>{img.hidden=true;};
const officialEmblem='.character-emblem-official,.hero-class-official';
document.addEventListener('error',e=>{if(e.target instanceof HTMLImageElement && e.target.matches(officialEmblem))hideEmblem(e.target);},true);
document.querySelectorAll(officialEmblem).forEach(img=>{if(img.complete && !img.naturalWidth)hideEmblem(img);});
