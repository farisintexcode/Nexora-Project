{{-- Recorded message; the Smart Dialer reuses it when recordings handle answered calls. --}}
<div class="grid gap-4" x-data="ccAudioSource()">
    <div class="flex flex-wrap gap-2">
        <label class="btn btn-secondary btn-sm cursor-pointer has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-4"><x-icon name="upload" class="size-4" /><span x-text="audio ? 'Replace with a file' : 'Upload audio file'"></span><input type="file" accept="audio/*" class="sr-only" @change="upload($event)"></label>
        <button type="button" class="btn btn-secondary btn-sm" x-show="!recording" @click="startRecording()"><x-icon name="mic" class="size-4" />Record message</button>
        <button type="button" class="btn btn-danger btn-sm" x-show="recording" x-cloak @click="stopRecording()"><x-icon name="stop" class="size-4" />Stop recording</button>
        <button type="button" class="btn btn-secondary btn-sm" x-show="audio?.source !== 'library'" x-cloak @click="useSample()"><x-icon name="file" class="size-4" />Use sample message</button>
    </div>
    <div x-show="recording" x-cloak role="status" class="flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><span class="size-2.5 animate-pulse rounded-full bg-red-600"></span><span>Recording (simulated) <span class="font-semibold tabular-nums" x-text="$store.cc.clock(seconds)"></span></span></div>
    <template x-if="audio && !recording">
        <div class="grid gap-3">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm"><div class="min-w-0"><p class="truncate font-semibold" x-text="audio.name"></p><p class="text-xs text-ink-500" x-text="`${ { library: 'Sample message', upload: 'Uploaded file', recording: 'Simulated recording' }[audio.source] } · ${$store.cc.clock(audio.duration)}`"></p></div><button type="button" class="btn btn-ghost" @click="remove()"><x-icon name="trash" class="size-4" />Remove</button></div>
            <x-call-centre.audio-player />
        </div>
    </template>
    <p x-show="!audio && !recording" class="rounded-xl border border-dashed border-ink-200 bg-ink-50 p-6 text-center text-sm text-ink-600">No audio chosen. Upload a file, record a message or use the sample.</p>
    <p class="field-help">MP3, WAV or M4A up to 10 MB. The file stays in this browser and is not uploaded. Recording does not use the microphone.</p>
    <p x-show="audioError" x-cloak role="alert" class="text-sm text-red-700" x-text="audioError"></p>
    <x-call-centre.form.error field="audio" />
</div>
