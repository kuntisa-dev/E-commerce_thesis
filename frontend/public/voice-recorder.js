// Runs on the browser's audio thread. Downmix to mono in the node, then
// average input samples into 16 kHz PCM packets of 100 ms each.
class VoiceProcessor extends AudioWorkletProcessor {
  constructor() {
    super();
    this.samples = new Int16Array(1600);
    this.index = 0;
    this.phase = 0;
    this.sum = 0;
    this.count = 0;
  }

  process(inputs) {
    const input = inputs[0][0];
    if (!input) return true;
    for (const value of input) {
      this.sum += value;
      this.count++;
      this.phase += 16000;
      if (this.phase < sampleRate) continue;
      this.phase -= sampleRate;
      const level = Math.max(-1, Math.min(1, this.sum / this.count));
      this.samples[this.index++] = Math.round(level * 32767);
      this.sum = this.count = 0;
      if (this.index === this.samples.length) {
        this.port.postMessage(this.samples, [this.samples.buffer]);
        this.samples = new Int16Array(1600);
        this.index = 0;
      }
    }
    return true;
  }
}

registerProcessor("voice-recorder", VoiceProcessor);
