/**
 * The sound of a new order. Browsers only play sound after the person touched the page once, so this gets
 * ready at the first click or key.
 */
let audio: AudioContext | null = null;

export function prepareSound(): () => void {
    const wake = () => {
        audio ??= new AudioContext();
        if (audio.state !== 'running') {
            void audio.resume().catch(() => undefined);
        }
    };
    // Signing in was a click on this page already.
    if (navigator.userActivation?.hasBeenActive) {
        wake();
    }
    window.addEventListener('pointerdown', wake);
    window.addEventListener('keydown', wake);

    return () => {
        window.removeEventListener('pointerdown', wake);
        window.removeEventListener('keydown', wake);
    };
}

export const canRing = (): boolean => audio?.state === 'running';

/** Two rising notes, twice. With several tabs open, only one of them rings. */
export function ring(): void {
    if (!canRing()) {
        return;
    }
    if (navigator.locks) {
        void navigator.locks.request('amana-ring', { ifAvailable: true }, async (mine) => {
            if (mine) {
                chime();
                await new Promise((done) => setTimeout(done, 1500));
            }
        });
    } else {
        chime();
    }
}

const NOTES = [
    { after: 0, frequency: 784 },
    { after: 0.16, frequency: 1175 },
    { after: 0.6, frequency: 784 },
    { after: 0.76, frequency: 1175 },
];

function chime(): void {
    const context = audio!;
    for (const { after, frequency } of NOTES) {
        const start = context.currentTime + after;
        const tone = context.createOscillator();
        const volume = context.createGain();
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0.0001, start);
        volume.gain.exponentialRampToValueAtTime(0.35, start + 0.015);
        volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.5);
        tone.connect(volume).connect(context.destination);
        tone.start(start);
        tone.stop(start + 0.5);
    }
}
