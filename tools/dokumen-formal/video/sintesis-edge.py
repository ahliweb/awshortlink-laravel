#!/usr/bin/env python3
"""Sintesis narasi lewat Microsoft Edge TTS (paket edge-tts) untuk bangun.mjs.

Masukan: berkas JSON berisi daftar [{ "keluaran": "jalur.mp3", "teks": "...", "suara": "id-ID-GadisNeural",
"kecepatan": "+0%", "nada": "+0Hz" }]. Konten yang disintesis adalah naskah publik (video panduan);
tidak ada rahasia atau data pribadi. Skrip ini hanya dipanggil bangun.mjs untuk kalimat yang belum ada di
cache beku; render video tidak pernah memanggil layanan ini.
"""
import asyncio
import json
import sys

import edge_tts

PARALEL = 3
PERCOBAAN = 4


async def satu(sem, item):
    async with sem:
        for percobaan in range(1, PERCOBAAN + 1):
            try:
                c = edge_tts.Communicate(
                    item["teks"], item["suara"],
                    rate=item.get("kecepatan", "+0%"), pitch=item.get("nada", "+0Hz"),
                )
                await c.save(item["keluaran"])
                return
            except Exception as e:  # noqa: BLE001 - layanan daring, ulangi dengan jeda
                if percobaan == PERCOBAAN:
                    raise
                print(f"ulang ({percobaan}) {item['keluaran']}: {type(e).__name__}", file=sys.stderr)
                await asyncio.sleep(2 * percobaan)


async def main(daftar):
    sem = asyncio.Semaphore(PARALEL)
    await asyncio.gather(*(satu(sem, it) for it in daftar))


if __name__ == "__main__":
    with open(sys.argv[1], encoding="utf-8") as f:
        daftar = json.load(f)
    asyncio.run(main(daftar))
    print(f"{len(daftar)} kalimat disintesis ({edge_tts.__name__} {getattr(edge_tts, '__version__', '?')})")
