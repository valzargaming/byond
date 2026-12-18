# 15 — Binary formats, compiler artifacts, resource containers, and savefiles

This document extends [`07-dm-compiler-and-runtime-formats.md`](07-dm-compiler-and-runtime-formats.md)
with observed byte-level layouts of the files produced and consumed by BYOND
516.1692: `.dmb`, `.rsc`, `.dmi`, `.sav`, plus compiler CLI dump formats.

Method: the shipped `dm.exe` and `dd.exe` were run under Wine in an isolated
prefix to compile probe projects and execute a minimal world that wrote a
savefile, then the resulting files were inspected byte-for-byte. Probe inputs
were synthetic textbook sources; no BYOND binaries were modified.

Evidence labels:

- **Proven (observed)**: bytes/structure directly measured from generated files.
- **Proven (binary)**: constants/strings/disassembly in `byondcore.dll`.
- **Inferred**: field naming/boundaries where only layout and behavior are
  measured.

---

## 1. `.dmb` world binary

### 1.1 Header

The file begins with two ASCII lines followed by binary feature words
(**Proven observed**, matching the writer at `0x100b4e20`–`0x100b4ec0`):

```text
world bin v516\n
min compatibility v514 <N>\n
```

- `world bin v%u\n` is emitted with `0x204` (516).
- `min compatibility v%u %u\n` is emitted when compiler compatibility is
  `>= 0x19f` (415); otherwise the older `min compatibility v%u\n` format is
  used. The two values are compatibility major and a feature/build-related
  minimum.
  - Probe A (`test.dm`: world name/New, mob verb) → `min compatibility v514 468`.
  - Probe B (`fmtprobe.dm`: types, vars, proc, icon refs, client script,
    list/animate) → `min compatibility v514 500`.
  - Probe C (`sp.dm`: savefile world) → `min compatibility v514 468` (a second
    variant compiled with runtime/savefile-version assignments produced
    `min compatibility v515 468`); the second number is feature/build-related.
- Immediately after the header:
  - `u32 LE feature_flags` (written by `0x10251e60`): observed `0x00000100`
    for Probe B/C and `0x00000340` for Probe A.
  - If `feature_flags & 0x80000000`, a second `u32` follows (`0x10431ccc`).
  - The saver derives some bits: `0x20000` if debug/legacy flag, `0x40000000`
    from `0x10100530()` (stored as bit30), bit30 mirrored to
    `0x1043370c`; bit31 indicates the extra word. Exact semantic names of all
    flags are not exposed in strings (**Inferred** feature/option bitfield).

Observed `test.dmb` start:

```text
000000: 77 6f 72 6c 64 20 62 69 6e 20 76 35 31 36 0a
00000f: 6d 69 6e 20 63 6f 6d 70 61 74 69 62 69 6c 69
000020: 74 79 20 76 35 31 34 20 34 36 38 0a
00002a: 40 03 00 00   ...   (u32 feature_flags = 0x340)
```

Observed `fmtprobe.dmb` start:

```text
000000: world bin v516\n
00000f: min compatibility v514 500\n
00002a: 00 01 00 00   ...   (u32 feature_flags = 0x100)
```

### 1.2 Body sections

After the header/flags, the writer calls a sequence of internal section writers
(`0x100b4510`, `0x100ff8b0`, `0x10100ae0`, `0x10100a60`, `0x10100c10`,
`0x10100900`, `0x10100b90`, `0x10100e30`, `0x10100880`, `0x10100990`), then
serializes the map grid by scanning `world.maxz/maxy/maxx` cells
(`0x1010c550` / `0x1010c160`). The DMB contains:

- type/object definitions and initial variable values,
- proc/verb bytecode and argument/constant pools,
- string/resource reference tables,
- map tile/pop lookup and map cell data,
- optimizer/output tables and runtime option headers.

The body uses BYOND's internal variable-length/string table encoding; most
candidate strings are not stored as plain ASCII (e.g., `FmtProbe`, proc names,
and source paths do not appear in plaintext in the compiled file), so raw
`strings` on `.dmb` is not a reliable way to recover source symbols. Symbol
names are resolved through the compiled tables at load time; compiler output
`-o`/`-code_tree` is the direct way to inspect them (see §4).

### 1.3 Resource table tail

At the end of `.dmb` the compiler embeds a compact resource manifest matching
the generated `.rsc` records (**Proven observed**):

```text
... 20 00 20 00 00 00    (final fields of last map/runtime table)
u16 resource_count       (LE; Probe B = 2, Probe A = 0)
repeat resource_count:
    u32 resource_hash    (same 4 bytes as the RSC body hash, in file byte order)
    u8  resource_kind    (same kind byte as RSC body: 0 raw/script, 3 .dmi, ...)
```

- Probe A (no single-quoted resources): tail `... 20 00 20 00 00 00 00 00`
  (count 0).
- Probe B (resources `dummy.dmi`, `probe.dms`): tail
  `... 20 00 20 00 00 00 02 00 4c 51 b7 01 03 aa d5 58 61 00`
  → count 2, `(hash=4c51b701, kind=3 .dmi)`, `(hash=aad55861, kind=0 raw/.dms)`.

This explains why worlds compiled before resources arrive can identify resource
cache entries by hash and why `.rsc` and `.dmb` must stay in sync.

### 1.4 Version/load validation (binary strings)

The loader (`byondcore.dll`) checks headers/version/compatibility and emits
(**Proven** strings):

```text
corrupt headers in world file
corrupt map data in world file
corrupt world file
Bad world!
world file from newer version is incompatible with this server
world file from older version is incompatible with this server
Error: server is out of date (world compiled for at least version %u). You are running version %s...
Error: world out of date (compiled for version %u).
Executor options do not match (%s).
executor options in world file are incorrect
world bin v%u
min compatibility v%u %u
```

Runtime option words (`0x10431cc8` flags, secondary `0x10431ccc`) control
debug/profile/safe/executor compatibility and are validated against the
server's expectations.

---

## 2. `.rsc` resource container

### 2.1 Record layout

`.rsc` is **not** a single header + blob; it is a sequence of records appended
over time. Each record (**Proven observed** across 19-resource and incremental
recompiles):

```text
u32 body_len          (LE; length of following 1+17+name+data)
u8  active            (1 = live entry, 0 = obsolete/deleted entry)
body[body_len]:
    u8   kind          (resource type/class byte; see table)
    u32  hash          (4-byte hash/checksum in file byte order; see §2.3)
    u32  mtime         (Unix seconds, LE)
    u32  ctime         (Unix seconds, LE)
    u32  data_size     (LE)
    char name[]        (NUL-terminated resource path, e.g. "dummy.dmi")
    u8   data[data_size]
```

The fixed body prefix is 17 bytes (`kind` 1 + `hash` 4 + `mtime` 4 + `ctime`
4 + `data_size` 4); `body_len = 17 + strlen(name)+1 + data_size`.

Example Probe B (`dummy.dmi`, 27 bytes; name length 9 + 10 including NUL; body
= 17+10+27 = 54 = `0x36`):

```text
0000: 36 00 00 00 01 03 59 b7 01 26 cd a8 24 6b cc a8
0010: 24 6b 1b 00 00 00 64 75 6d 6d 79 2e 64 6d 69 00
0020: 6e 6f 74 2d 61 2d 72 65 61 6c 2d 64 6d 69 2d 62
0030: 75 74 2d 72 65 73 6f 75 72 63 65
```

- `36 00 00 00` = body len 54.
- `01` at `0x04` = active live entry.
- body starts `0x05`: kind `03` (`.dmi`), hash `59 b7 01 26`, mtime
  `cd a8 24 6b` = `0x6b24a8cd`, ctime `cc a8 24 6b` = `0x6b24a8cc`, size
  `0x1b` = 27, name `"dummy.dmi\0"`, data `"not-a-real-dmi-but-resource"`.

### 2.2 Incremental update / clean compile behavior

**Proven observed** when `dummy.dmi` changed and project recompiled without
`-clean`:

- The previous record's `active` byte at `0x04` was rewritten from `0x01` to
  `0x00` (obsolete marker).
- A new active record for the changed file was appended at the end of `.rsc`
  with the new size/hash/times/data; old unchanged records (`probe.dms`) were
  not duplicated.
- Repeated compiles can leave historical inactive records in `.rsc`.
- `dm.exe -clean` / Dream Maker **Clean Compile** wipes `.rsc` first, removing
  obsolete records. The compiler `-l` listing includes all resources.
- Strings in `byondcore.dll`: `Resource conflict: files %s and %s have the same
  CRC!`, `Resource conflict: ...` / `rsc entry '%s' is corrupt. A clean
  compile is necessary.`

### 2.3 Resource kind byte (observed mapping)

Compiled probe referencing 19 extension fixtures yielded:

| Kind byte | Extensions observed | Probable class (Inferred) |
|---:|---|---|
| `0x00` | `.txt`, `.html`, `.css`, `.js`, `.json`, `.dmf`, `.dms`, `.sav`, `.dmm`, `.dmp` | generic/raw/file |
| `0x02` | `.ogg`, `.wav` | sound/audio |
| `0x03` | `.dmi` | icon (DMI) |
| `0x05` | `.bmp` | bitmap image |
| `0x06` | `.png` | PNG image |
| `0x09` | `.zip` | zip archive |
| `0x0b` | `.jpg` | JPEG image |
| `0x0d` | `.gif` | GIF image |
| `0x0e` | `.ttf` | font |

The client/server also accept the broader extension lists from `Cache.cpp`
(`.jpeg`, `.mid/.midi/.mod/.s3m/.xm/.it/.oxm`, `.raw/.wma/.aiff/.mp3`,
`.ddmi`, `.otf`, ...) and classify them into the same resource kinds at
runtime (**Proven** strings; unobserved kinds **Inferred**). Kind byte is also
written into the `.dmb` resource manifest tail.

### 2.4 Hash/checksum field

The 4-byte `hash` is stable across RSC and DMB, changes whenever file content
changes, and is **not** zlib.crc32 of the raw bytes (e.g., `xtxt` gives
zlib.crc32 `0x6cb9d138`, stored bytes `85 bd 5d 9e`), nor MD5/SHA-1 prefixes.
BYOND's cache uses it as the resource CRC/identity for client/server cache
lookup and `rsc` conflict detection; the exact hash function is not exposed in
the header strings (**Proven** value/use, algorithm **Unknown**; could be an
internal seeded CRC/hash). Do not assume standard zlib CRC when parsing.

### 2.5 Special `.rsc` variants

From `byondcore` strings/docs: `.rsc` (compiled world), `.dyn.rsc` (dynamic
resource cache), `.flash.rsc` (Flash resources), `http_cache.rsc` (HTTP cache),
`byond.rsc` (client-side resource cache), `buggy.rsc` (corrupt cache copy
fallback). Caches use `ReadCacheItem`/`WriteCacheItem` with CRC lookup, temp
cosmetic files, and `Resource conflict` diagnostics.

---

## 3. `.dmi` icon format

**Proven (binary strings/format markers + CHM manual)**:

- A `.dmi` is a **PNG file whose metadata/comments carry DMI structure**. The
  text header/footer markers are:

```text
# BEGIN DMI
version = 4.0
    width = <int pixels>
    height = <int pixels>
state = "<name>"
    dirs = <1|4|8>
    frames = <count>
    delay = <float>[,<float>...]
    loop = <count>
    rewind = 1
    movement = 1
    hotspot = <x>,<y>,<frame>
Description
Comment
# END DMI
```

- Icon hierarchy: file → state (`icon_state`) → movie (frames × directions) →
  pixmap. Movement states have the same name as normal states with an `M`
  flag (`movement=1`); the client picks moving vs stationary automatically.
  `dirs` can be 1, 4, or 8; diagonal dirs are `NORTHEAST`/`NORTHWEST`/
  `SOUTHEAST`/`SOUTHWEST`.
- `delay` is in 1/10 s per frame; `loop` controls repeats; `rewind=1` plays
  forward then backward; `hotspot` gives cursor x/y/frame.
- `DMIcon`/`DMGraphic`/`DMFrameBase` runtime model: `numTiles`,
  `tileWidth/Height`, `widthInTiles/heightInTiles`, `fullWidth/Height`,
  `insert`/`remove`/`sort`, `convertNative`, `HashFrames`, `SaveMemory`,
  `EstimateMemory`, refcount methods (**Proven** exports).
- Legacy DMI v3 files are converted on load; Dream Maker warns/upgrades to
  `4.0` (`DMI (v3) to DMI (v4)`). `DMIcon` converts pixel buffers to native
  formats (`convertNative`).
- Dream Maker's editor hierarchy and big-icon limitations are in doc 14 §3.4;
  icon operations (`Turn/Flip/Shift/Blend/MapColors/Scale/Crop/GetPixel/
  Insert`) are in doc 10 §5.

---

## 4. DM compiler CLI outputs (probe observations)

Running `dm.exe` from the shipped 516.1692 distribution produced (**Proven**):

### 4.1 Normal/verbose compile

```text
DM compiler version 516.1692
loading fmtprobe.dme
including fmtprobe.dme
including fmtprobe.dm
Parsing stage complete.
Assigning parent types
Generation pass #1
Generation pass #2
Generation pass #3
Generation pass #4
Processing objects
saving fmtprobe.dmb
fmtprobe.dmb - 0 errors, 0 warnings (12/17/26 9:30 pm)
Total time: 0:00
```

`-l` adds:

```text
Source Files:
fmtprobe.dme
fmtprobe.dm
probe.dms
dummy.dmi
```

### 4.2 `-o` XML object tree

`dm.exe -o fmtprobe.dme` emits an XML tree on stdout:

```xml
<?xml version="1.0" encoding="utf-8" ?>
<dm>
    <object file="fmtprobe.dm:2">world
        <var file="fmtprobe.dm:3">name
            <val file="fmtprobe.dm:3">"FmtProbe"</val>
        </var>
        ...
        <proc file="fmtprobe.dm:8">New</proc>
    </object>
    <area file="fmtprobe.dm:12">area
        <area file="fmtprobe.dm:12">room
            <var file="fmtprobe.dm:13">layer
                <val file="fmtprobe.dm:13">1</val>
            </var>
        </area>
    </area>
    ...
</dm>
```

- Root `<dm>`.
- Type elements are named after root kinds: `<object>`, `<area>`, `<turf>`,
  `<obj>`, `<mob>` (nested for child types); source position via
  `file="path:line"`.
- `<var file="...">name <val file="...">value</val></var>`;
- `<proc file="...">name</proc>`, `<verb file="...">name</verb>`.
- Includes prelude standard objects/vars/procs (e.g., `north`, constants) as
  well as project types.

### 4.3 `-code_tree` dump

`dm.exe -code_tree fmtprobe.dme` writes an indented parser/expansion tree to
stdout beginning with:

```text
var
    const
        NORTH
            =
                 (1)
        SOUTH
...
```

It expands the entire embedded prelude and project code, operator nodes, and
constant values; useful for verifying preprocessor/macro expansion but very
large (includes all prelude constants and procs).

### 4.4 `-dump_map` output (`.dmm` text format)

`dm.exe -dump_map fmtprobe.dme` wrote `dump.dmm` (CRLF text):

```text
"a" = ()

(1,1,1, 4,3,1) = {""}
```

For a map with no map entries, a default dictionary entry `"a" = ()` and a
single block spanning `(1,1,1)` to `(maxx,maxy,maxz)` with empty content.
General `.dmm` format (from compiler strings/help and observed output):

```text
"<symbol>" = (/path, /other/path{var = value; ...})
...
(x1,y1,z1, x2,y2,z2) = {"
<encoded tile keys row by row>
"}
```

- Map symbols identify a tuple of area/turf/obj/mob prototypes plus
  instance-edited variables.
- Each coordinate block covers `(x1..x2, y1..y2, z1..z2)`; tile lines are
  space-separated symbol strings.
- Multiple included `.dmm` maps occupy consecutive z levels in include order.

---

## 5. Savefile (`.sav`) format and exported text

### 5.1 Logical model recap

**Proven** (`Sfile.cpp` strings + doc 12): a savefile is one filesystem file
containing a rooted directory tree, each directory having named child
directories and a data buffer; variables are serialized with type tags,
reference deduplication, object subdirectories (`type` + custom `Write`/`Read`
data), version/build compatibility fields, lock metadata, CRC/read cache, and
recovery/export paths.

### 5.2 Observed binary header / sample

A probe world ran under `dd.exe -trusted` with:

```dm
var/savefile/F = new/savefile("probe.sav")
F["num"] << 123.5
F["int"] << 42
F["text"] << "hello world"
F["list"] << list(1,"two",3)
F["assoc"] << list("a"=1,"b"="bee")
var/obj/item/I = new
I.name = "widget"
I.value = 10        // initial value is 9
F["obj"] << I
```

The resulting `probe.sav` was 363 bytes (sample hex start):

```text
000000: 10 00 00 00 01 04 02 00 00 27 01 00 00 00 00 00
000010: 00 02 02 00 00 0d 00 00 00 01 00 00 00 00 ff ff
000020: ff ff 00 00 00 00 00 15 00 00 00 01 01 00 00 00
000030: 00 00 00 00 03 3d 29 08 05 00 00 00 3e 43 4c a2
000040: 1c 15 00 00 00 01 02 00 00 00 00 00 00 00 03 3a
000050: 32 11 05 00 00 00 3e 43 4c 7d 1c 1f 00 00 00 01
...
```

- The file starts with record/header framing including `10 00 00 00`.
- Two fields vary with `savefile.byond_version`/`byond_build`: the default
  sample has `00 00 00 00` at `0x11..0x14`; setting `byond_version=514`,
  `byond_build=1600` produced `02 02 40 06`; setting `byond_version=123`,
  `byond_build=456` produced `7b 00 c8 01`. This matches a **`u16 LE version`
  at offset `0x11` followed by `u16 LE build` at offset `0x13`** in this
  sample (514=`0x0202`, 1600=`0x0640`; 123=`0x007b`, 456=`0x01c8`).
- Strings/numbers are serialized in tagged records; type/name of objects is
  encoded; compressed/encoded structure beyond this header is not fully
  reversed here (**Observed** header fields, remainder opaque/unknown), and
  the documented logical model is authoritative for behavior.
- `savefile` binary format can contain nested savefile data, object reference
  tables, and file data as base64 in exported text (doc 12 §5).

### 5.3 ExportText syntax (human-readable savefile)

`F.ExportText("/", "probe.txt")` produced (CRLF line endings):

```text
num = 123.5
int = 42
text = "hello world"
list = list(1,"two",3)
assoc = list("a" = 1,"b" = "bee")
obj = object(".0")
    .0
        type = /obj/item
        name = "widget"
```

- Root variables are `name = value` lines; keys are directory/buffer names.
- Strings are quoted; numbers plain; lists `list(...)`, associative lists
  `list("key" = value,...)`; objects `object("<id>")` followed by an indented
  subtree whose node id is the object reference (`".0"`), containing
  `type = /path` and stored var lines.
- **Default-value omission (new finding)**: when `value` retained its prototype
  initial value (`9`), it was omitted from the saved object; when changed to
  `10`, `value = 10` appeared. Save serialization writes only vars differing
  from prototype `initial` values (plus `type` and explicitly written vars),
  reducing file size. This applies to `ExportText` and the binary save.
- `ImportText` parses this same syntax; errors include line-number/context
  diagnostics and base64/checksum validation for `filedata(...)` blocks.
- Runtime `savefile` APIs, locking, corruption auto-recovery (`_bad_*.sav/.txt`,
  `_lost.txt`), `byond_version/byond_build` feature gating, and safety-path
  restrictions are specified in doc 12 §5.

---

## 6. Other project/source files

| File | Observed/known format |
|---|---|
| `.dme` | Text project file: includes `#include "file"` lines, libraries, packaging settings, `#define`? (normal DM preprocessor directives); compiler reads as entry point. |
| `.dm` | DM source (indentation-structured language; tabs/spaces significant, `#include`, `#define`, `#pragma`). |
| `.dmm` | Text dictionary + coordinate blocks (see §4.4); maps included in z-order. |
| `.dmp` | Binary/compiled map-pop prototype & instance edit data used by Dream Maker and compiler (`DungBuilder::LoadDMP`/`SaveDMP`; map-pop getters in doc 07). |
| `.dmf` | Skin text/XML model (doc 11/appendix); default `cfg/byond.dmf`. |
| `.dms` | DM Script text (client script / connection script / aliases/macros; doc 11 §3.3). |
| `.rsc` | Compiled resources (this doc §2); variants `.dyn.rsc`, `.flash.rsc`, `http_cache.rsc`, `byond.rsc`. |
| `.dmb` | Compiled world (this doc §1). |
| `.sav` | Savefile (this doc §5). |
| `include.txt` | Compiler-generated source/include manifest written during build (`MakeIncludeFile`, `saving include.txt` strings). |
| `dump.dmm` | Output of `dm.exe -dump_map` (text `.dmm`-format dump). |

---

## 7. Evidence files and limitations

- Probe artifacts were generated in `/tmp/opencode/byond-fmt`,
  `/tmp/opencode/byond-rscprobe`, and `/tmp/opencode/byond-savprobe`
  (outside the repository) and are summarized above; the probe source and
  observed outputs are reproducible with `dm.exe`/`dd.exe` under Wine.
- **Proven**: DMB header format/flags/tail resource table; RSC record layout,
  active/deleted append behavior, kind bytes, timestamps/size/name/data;
  savefile header version/build fields, export text grammar, default omission;
  compiler CLI XML/code-tree/dump-map outputs.
- **Unknown**: exact DMB body section encoding and bytecode layout; exact RSC
  hash algorithm; full savefile binary node/record encoding beyond header and
  exported semantics; DMI PNG-chunk placement specifics (the text metadata is
  proven, PNG chunk type/compression is standard DMI layout not separately
  exercised here).
- **Proven from binary/help**: DMI metadata format and hierarchy, DMB loader
  validation strings, resource cache variants/errors.
