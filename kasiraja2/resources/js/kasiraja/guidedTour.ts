import {ref} from 'vue';
export const guideCommand=ref(0);
export function startGuidedTour(){guideCommand.value++;}
export const practiceActive=ref(false);
