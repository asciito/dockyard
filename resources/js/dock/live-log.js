/*
 * <dock:live-log> (resources/views/dock/live-log.blade.php).
 *
 * Follows the end of the log: each time Livewire puts new text in the block,
 * it scrolls to the bottom while `following`. «Pause» stops it, and so does
 * scrolling up by hand; scrolling back to the bottom, or «Follow», resumes
 * it. The block is found again after each change: it appears with the first
 * output.
 *
 * Each change of `following` is announced with the `dock-live-log-follow`
 * event ({ following }), so a live log can stop reading while it is paused.
 */
import { registerAlpineData } from './alpine';

/** How close to the bottom still counts as at the end, in pixels. */
const END_SLACK = 8;

registerAlpineData('dockLiveLog', () => {
    // Kept out of Alpine's reactive data: a proxied observer cannot be called.
    let observer = null;

    return {
        following: true,

        init() {
            observer = new MutationObserver(() => this.followEnd());
            observer.observe(this.$el, { childList: true, subtree: true, characterData: true });

            this.$el.addEventListener('scroll', (event) => this.scrolled(event.target), {
                capture: true,
                passive: true,
            });
            this.$watch('following', (following) => this.$dispatch('dock-live-log-follow', { following }));
            this.followEnd();
        },

        destroy() {
            observer?.disconnect();
        },

        block() {
            return this.$el.querySelector('pre');
        },

        toggle() {
            this.following = !this.following;
            this.followEnd();
        },

        scrolled(target) {
            if (target !== this.block()) {
                return;
            }

            this.following = target.scrollHeight - target.scrollTop - target.clientHeight <= END_SLACK;
        },

        followEnd() {
            const block = this.block();

            if (this.following && block) {
                block.scrollTop = block.scrollHeight;
            }
        },
    };
});
