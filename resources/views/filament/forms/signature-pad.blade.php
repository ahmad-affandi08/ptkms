<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:ignore
        x-data="{
            state: $wire.$entangle('{{ $getStatePath() }}'),
            drawing: false,
            ctx: null,
            init() {
                const c = this.$refs.canvas
                const r = window.devicePixelRatio || 1
                c.width = c.offsetWidth * r
                c.height = c.offsetHeight * r
                this.ctx = c.getContext('2d')
                this.ctx.scale(r, r)
                this.ctx.lineWidth = 2
                this.ctx.lineCap = 'round'
                this.ctx.lineJoin = 'round'
                this.ctx.strokeStyle = '#111827'
                if (this.state) {
                    const img = new Image()
                    img.onload = () => this.ctx.drawImage(img, 0, 0, c.offsetWidth, c.offsetHeight)
                    img.src = this.state
                }
            },
            point(e) {
                const b = this.$refs.canvas.getBoundingClientRect()
                return [e.clientX - b.left, e.clientY - b.top]
            },
            start(e) {
                this.$refs.canvas.setPointerCapture(e.pointerId)
                this.drawing = true
                const [x, y] = this.point(e)
                this.ctx.beginPath()
                this.ctx.moveTo(x, y)
                this.ctx.lineTo(x + 0.01, y)
                this.ctx.stroke()
            },
            move(e) {
                if (!this.drawing) return
                const [x, y] = this.point(e)
                this.ctx.lineTo(x, y)
                this.ctx.stroke()
            },
            end() {
                if (!this.drawing) return
                this.drawing = false
                this.state = this.$refs.canvas.toDataURL('image/png')
            },
            clear() {
                this.ctx.clearRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height)
                this.state = null
            },
        }"
    >
        @php($readOnly = $isDisabled())
        <canvas
            x-ref="canvas"
            @unless ($readOnly)
                x-on:pointerdown.prevent="start($event)"
                x-on:pointermove.prevent="move($event)"
                x-on:pointerup="end()"
                x-on:pointercancel="end()"
            @endunless
            style="width: 100%; height: 140px; touch-action: none; border: 1px dashed #9ca3af; border-radius: 0.5rem; background: #fff; cursor: {{ $readOnly ? 'default' : 'crosshair' }};"
        ></canvas>
        @unless ($readOnly)
            <button type="button" x-on:click="clear()" class="mt-1 text-sm text-gray-500 underline">Hapus tanda tangan</button>
        @endunless
    </div>
</x-dynamic-component>
