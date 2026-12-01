import {initRaidRoom} from './raid-room.js?selection=modal';
import {initCountdown} from './countdown.js';
import {initLive} from './live.js?v=dialog';
import {initToast} from './toast.js';
import {initPlacement} from './placement.js';
import {initConfirm} from './confirm.js';
import {initForms} from './forms.js?v=dungeon-layout';
const state={refreshNow:null,picked:null,dragging:false};
const tick=initCountdown(state);
initLive(state,tick);
const say=initToast();
const placement=initPlacement(state,say);
initForms(placement,initConfirm);

initRaidRoom(state,say);

import {initWarArrival} from './war-arrival.js';
initWarArrival();
