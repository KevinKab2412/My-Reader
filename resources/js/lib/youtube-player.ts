/**
 * A thin wrapper around YouTube's IFrame Player API for an embed that is already on the page.
 *
 * The API has no "time changed" event, so while the video plays we ask the player for its current
 * time a few times a second and report it.
 */

/** How often, in milliseconds, to read the playing video's time. */
const POLL_INTERVAL = 250;

/** The parts of YT.Player this app uses. */
type YouTubePlayer = {
    getCurrentTime(): number;
    seekTo(seconds: number, allowSeekAhead: boolean): void;
    playVideo(): void;
    destroy(): void;
};

type YouTubeNamespace = {
    Player: new (
        element: HTMLIFrameElement,
        options: {
            events: {
                onReady?: () => void;
                onStateChange?: (event: { data: number }) => void;
            };
        },
    ) => YouTubePlayer;
    PlayerState: { PLAYING: number };
};

declare global {
    interface Window {
        YT?: YouTubeNamespace;
        onYouTubeIframeAPIReady?: () => void;
    }
}

let apiReady: Promise<YouTubeNamespace> | null = null;

function loadApi(): Promise<YouTubeNamespace> {
    apiReady ??= new Promise((resolve) => {
        if (window.YT?.Player) {
            resolve(window.YT);

            return;
        }

        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            previous?.();
            resolve(window.YT as YouTubeNamespace);
        };

        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.async = true;
        document.head.append(script);
    });

    return apiReady;
}

export type TrackedPlayer = {
    seek(seconds: number): void;
    destroy(): void;
};

/**
 * Follow the embedded video's playback, calling onTime with the current time (in seconds) while it plays
 * and onPlayingChange whenever it starts or stops.
 */
export function trackPlayer(
    iframe: HTMLIFrameElement,
    onTime: (seconds: number) => void,
    onPlayingChange: (playing: boolean) => void,
): TrackedPlayer {
    let player: YouTubePlayer | null = null;
    let ready = false;
    let timer: ReturnType<typeof setInterval> | null = null;
    let destroyed = false;

    const report = () => {
        if (ready && player) {
            onTime(player.getCurrentTime());
        }
    };

    const stopPolling = () => {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    };

    void loadApi().then((YT) => {
        if (destroyed) {
            return;
        }

        player = new YT.Player(iframe, {
            events: {
                onReady: () => {
                    ready = true;
                },
                onStateChange: ({ data }) => {
                    const playing = data === YT.PlayerState.PLAYING;
                    stopPolling();
                    report();
                    onPlayingChange(playing);

                    if (playing) {
                        timer = setInterval(report, POLL_INTERVAL);
                    }
                },
            },
        });
    });

    return {
        seek(seconds: number) {
            if (ready && player) {
                player.seekTo(seconds, true);
                player.playVideo();
                onTime(seconds);

                return;
            }

            // The API has not loaded yet: send the commands straight to the embed.
            iframe.contentWindow?.postMessage(
                JSON.stringify({
                    event: 'command',
                    func: 'seekTo',
                    args: [seconds, true],
                }),
                '*',
            );
            iframe.contentWindow?.postMessage(
                JSON.stringify({
                    event: 'command',
                    func: 'playVideo',
                    args: [],
                }),
                '*',
            );
        },
        destroy() {
            destroyed = true;
            stopPolling();
        },
    };
}
