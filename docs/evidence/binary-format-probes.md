# Evidence: compiler/resource/savefile probe artifacts

Generated with the shipped `dm.exe` and `dd.exe` 516.1692 under Wine in isolated
prefixes (no BYOND file modified). Summaries are in
[`../15-binary-formats-and-compiler-artifacts.md`](../15-binary-formats-and-compiler-artifacts.md).

## Probe projects

- `/tmp/opencode/byond-fmt/fmtprobe.dm`: `/world` with maxx/maxy/maxz/view/New,
  area/turf/obj/mob types, proc/verb, `animate`, icon reference `dummy.dmi`
  (27-byte synthetic file), `client.script = 'probe.dms'` (37-byte script).
  Compile produced `fmtprobe.dmb` 16,316 bytes and `fmtprobe.rsc` 128 bytes
  (later 188 bytes after modifying `dummy.dmi` without `-clean`).
- `/tmp/opencode/byond-rscprobe/rp.dm`: referenced 19 extension fixtures to map
  RSC kind bytes (`a.txt`, `.png`, `.ogg`, `.wav`, `.html`, `.css`, `.js`,
  `.json`, `.dmi`, `.bmp`, `.jpg`, `.gif`, `.ttf`, `.zip`, `.dmf`, `.dms`,
  `.sav`, `.dmm`, `.dmp`). Produced `rp.rsc` 610 bytes, 19 active records.
- `/tmp/opencode/byond-savprobe/sp.dm`: `/world/New()` wrote `probe.sav` with
  number, int, text, list, associative list, and an `/obj/item` with
  `name="widget"`, `value=10` (prototype default 9), flushed and ran
  `ExportText("/", "probe.txt")`, then `del world`. Run under `dd.exe
  probe.dmb 6201 -trusted -invisible -console`.
- Second/third variants tested `F.byond_version`/`F.byond_build`:
  `byond_version=514,byond_build=1600` and `123,456`.

## DMB header observations

```text
test.dmb header:     "world bin v516\nmin compatibility v514 468\n" + u32 0x340
fmtprobe.dmb header: "world bin v516\nmin compatibility v514 500\n" + u32 0x100
sp.dmb header:       "world bin v516\nmin compatibility v514 468\n" + u32 0x340
```

DMB tail resource table:

```text
test.dmb (no resources): ... 20 00 20 00 00 00 00 00
fmtprobe.dmb (2 res):    ... 20 00 20 00 00 00 02 00 4c 51 b7 01 03 aa d5 58 61 00
                          count=2, (hash 4c51b701, kind 3), (hash aad55861, kind 0)
```

## RSC record layout observed

Fresh `rp.rsc` (19 records, all active flag 1):

| Name | kind byte | hash bytes | mtime | ctime | size |
|---|---:|---|---|---|---:|
| a.txt | 0x00 | 85 bd 5d 9e | 0x6b24a95c | 0x6b24a95b | 4 |
| a.png | 0x06 | 84 a4 e8 9c | ... | ... | 4 |
| a.ogg | 0x02 | 84 73 28 90 | ... | ... | 4 |
| a.wav | 0x02 | db 9b a3 9f | ... | ... | 4 |
| a.dmi | 0x03 | 1e 53 a5 94 | ... | ... | 4 |
| a.bmp | 0x05 | 39 5c 47 97 | ... | ... | 4 |
| a.jpg | 0x0b | 84 ce 32 92 | ... | ... | 4 |
| a.gif | 0x0d | 2b e9 56 95 | ... | ... | 4 |
| a.ttf | 0x0e | 2b 72 5a 9e | ... | ... | 4 |
| a.zip | 0x09 | 39 e0 cd 98 | ... | ... | 4 |
| html/css/js/json/dmf/dms/sav/dmm/dmp | 0x00 | varies | ... | ... | size |

Body prefix is 17 bytes (`kind`, `hash[4]`, `mtime`, `ctime`, `size`), followed
by NUL-terminated name and raw data; record wrapper is `u32 body_len`, `u8
active`.

Incremental recompile (changed `dummy.dmi` from 27 to 28 bytes without
`-clean`): old record's `active` byte at file offset `0x04` changed `01→00`;
new 60-byte record appended at end with updated size/times/hash/data:
`37 00 00 00 01 03 4c 51 b7 01 05 a9 24 6b 05 a9 24 6b 1c 00 00 00
"dummy.dmi\0" "not-a-real-dmi-but-resource2"`.

## Savefile probe

`probe.txt` produced by `ExportText`:

```text
num = 123.5
int = 42
text = "hello world"
list = list(1,"two",3)
assoc = list("a" = 1,"b" = "bee")
obj = object(".0")
    .0
        type = /obj/item
        value = 10
        name = "widget"
```

When `value` was left at prototype default `9`, the `value` line was absent from
both `ExportText` and the binary save; changing it to `10` made it appear.

`probe.sav` (363 bytes) start:

```text
000000: 10 00 00 00 01 04 02 00 00 27 01 00 00 00 00 00
000010: 00 02 02 00 00 0d 00 00 00 01 00 00 00 00 ff ff
000020: ff ff 00 00 00 00 00 15 00 00 00 01 01 00 00 00
000030: 00 00 00 00 03 3d 29 08 05 00 00 00 3e 43 4c a2
```

Default header bytes at `0x11..0x14`: `00 00 00 00`. Variants:
- `byond_version=514`, `byond_build=1600` → `0x11..0x14 = 02 02 40 06`.
- `byond_version=123`, `byond_build=456` → `0x11..0x14 = 7b 00 c8 01`.

Thus in this sample `u16 LE version` is at `0x11`, `u16 LE build` at `0x13`.

## Compiler `-o` / `-code_tree` / `-dump_map` captures

- `-o` output XML object tree (`<dm>`, `<object>`, `<var><val>`, `<proc>`,
  `<verb>`, file/line attributes).
- `-code_tree` output expanded prelude + project tree (starts with `var/const`
  nodes).
- `-dump_map` wrote `dump.dmm`:

```text
"a" = ()

(1,1,1, 4,3,1) = {""}
```
