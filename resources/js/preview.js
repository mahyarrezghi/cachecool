export function devicePreview({ desktopWidth = 1280, mobileWidth = 390 } = {}) {
    return {
        previewScale: 1,
        previewFrameHeight: 0,

        mountPreview(isMobile) {
            if (this._previewMounted) {
                return;
            }

            this._previewMounted = true;

            const refit = () => this.fitPreview(isMobile());

            this.$nextTick(refit);
            window.addEventListener('resize', refit);

            if (typeof ResizeObserver !== 'undefined' && this.$refs.previewArea) {
                this._previewObserver?.disconnect();
                this._previewObserver = new ResizeObserver(refit);
                this._previewObserver.observe(this.$refs.previewArea);
            }
        },

        fitPreview(isMobile) {
            const area = this.$refs.previewArea;

            if (!area) {
                return;
            }

            if (isMobile) {
                this.previewScale = 1;
                this.previewFrameHeight = area.clientHeight;

                return;
            }

            if (!area.clientWidth || !area.clientHeight) {
                return;
            }

            this.previewScale = Math.min(1, area.clientWidth / desktopWidth);
            this.previewFrameHeight = area.clientHeight / this.previewScale;
        },

        previewShellStyle(isMobile) {
            return isMobile ? `max-width:${mobileWidth}px` : '';
        },

        previewFrameStyle(isMobile) {
            if (isMobile) {
                return 'width:100%;height:100%';
            }

            return `width:${desktopWidth}px;height:${this.previewFrameHeight}px;transform:scale(${this.previewScale});transform-origin:top left`;
        },
    };
}
