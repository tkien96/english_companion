"""Read lines aloud with local Piper voices.

Usage: speak.py VOICES OUT < lines.json
Each line has id, language and spoken. Writes OUT/<id>.mp3 and prints the id when that file is ready.
"""
import json
import pathlib
import re
import sys

import lameenc
import numpy as np
from piper_tts import PiperVoice, SynthesisConfig

RATE = 22050
FILES = {'vi': 'vi_VN-vais1000-medium', 'f': 'en_US-hfc_female-medium', 'm': 'en_US-ryan-medium'}
SPEAKERS = {'Mai': 'f', 'Alex': 'f', 'Kiên': 'm'}
# The Vietnamese voice cannot read English, so borrowed words are written the way they sound.
VIETNAMESE = {'CRM': 'xi a em', 'API': 'ây pi ai', 'email': 'i meo', 'web': 'uép', 'Alex': 'A-lếch', '+': 'cộng'}
ENGLISH = {'’': "'", 'Kiên': 'Kee-en', 'CRM': 'C R M', 'API': 'A P I', 'Hanoi': 'Hah-noy'}

voices_dir, out = map(pathlib.Path, sys.argv[1:3])
voices = {}


def silence(seconds):
    return np.zeros(int(RATE * seconds), dtype=np.float32)


def say(voice, text):
    if voice not in voices:
        voices[voice] = PiperVoice.load(str(voices_dir / f'{FILES[voice]}.onnx'))
        assert voices[voice].config.sample_rate == RATE
    for word, sound in (VIETNAMESE if voice == 'vi' else ENGLISH).items():
        text = re.sub(rf'(?<!\w){re.escape(word)}(?!\w)' if word.isalpha() else re.escape(word), sound, text)
    speed = SynthesisConfig(length_scale=1.12 if voice == 'vi' else 1.25)
    audio = np.concatenate([chunk.audio_float_array for chunk in voices[voice].synthesize(text.strip(), speed)])
    loud = np.flatnonzero(np.abs(audio) > 0.01)
    audio = audio[max(0, loud[0] - 1300):loud[-1] + 2200]
    audio = audio * (0.09 / np.sqrt(np.mean(audio[np.abs(audio) > 0.01] ** 2)))
    return audio * min(1, 0.95 / np.abs(audio).max())


def render(language, spoken):
    if language == 'vi-VN':
        parts = [('vi', spoken)]
    else:
        names = '|'.join(SPEAKERS)
        turns = re.findall(rf'({names}): (.+?)(?= (?:{names}): |$)', spoken)
        parts = [(SPEAKERS[name], text) for name, text in turns] or [('m', spoken)]
    audio = [silence(.15)]
    for index, (voice, text) in enumerate(parts):
        audio += [silence(.45)] * bool(index) + [say(voice, text)]
    pcm = (np.concatenate(audio + [silence(.45)]) * 32767).astype('<i2').tobytes()
    encoder = lameenc.Encoder()
    encoder.set_bit_rate(96)
    encoder.set_in_sample_rate(RATE)
    encoder.set_channels(1)
    encoder.set_quality(2)
    encoder.silence()
    return bytes(encoder.encode(pcm)) + bytes(encoder.flush())


done = {}
for line in json.loads(sys.stdin.buffer.read()):
    key = line['language'], line['spoken']
    if key not in done:
        done[key] = render(*key)
    (out / f"{line['id']}.mp3").write_bytes(done[key])
    print(line['id'], flush=True)
