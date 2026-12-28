<dialog id="trimmer" aria-labelledby="trim-title">
    <form>
        <div class="trim-row">
            <strong id="trim-title">Trim clip</strong>
            <button type="button" class="quiet" id="trim-cancel">Cancel</button>
        </div>
        <video playsinline preload="none" id="trim-preview"></video>
        <div class="trim-row">
            <button type="button" id="trim-play">▶ Preview</button>
            <output id="trim-length"></output>
            <button type="button" class="quiet" id="trim-reset">Reset</button>
        </div>
        @foreach(['start' => 'Start', 'end' => 'End'] as $point => $label)
            <div class="trim-row">
                <label for="trim-{{ $point }}">{{ $label }} <output id="{{ $point }}-time"></output></label>
                <button type="button" data-point="{{ $point }}" data-step="-1" aria-label="{{ $label }} one second earlier">−</button>
                <input id="trim-{{ $point }}" type="range" min="0" step="1">
                <button type="button" data-point="{{ $point }}" data-step="1" aria-label="{{ $label }} one second later">+</button>
            </div>
        @endforeach
        <p id="trim-status" aria-live="polite"></p>
        <button id="trim-save">Save clip</button>
    </form>
</dialog>
