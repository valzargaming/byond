# 13 — Protocol codec and message-handler semantics

This document deepens [`05-network-protocol.md`](05-network-protocol.md) with
the exact payload reader/writer primitives, handshake feature parsing,
version-dependent field widths, typed Cid value encoding, and decoded field
schemas for the observed bootstrap message set and major client/server
handlers. The complete per-opcode handler/read-signature tables are in
[`appendices/opcode-semantics.md`](appendices/opcode-semantics.md); raw observed
bytes remain in [`evidence/decoded-session.md`](evidence/decoded-session.md).

Evidence is from direct disassembly of `byondcore.dll` (`client/clink.cpp`,
`client/Cmsg.cpp`, `client/Cthing.cpp`, `server/slink.cpp`, `server/Slinkdef.cpp`
string paths and `Msg` codec functions), plus the live minimal-world capture.
Labels: **Proven** (disassembly/observed), **Inferred** (semantic naming where
only call graph/structure is proven).

---

## 1. Message container and codec primitives

### 1.1 `Msg` container (byondcore)

The shared message object used by client/server sockets has these fields
(confirmed by reader/writer and `Msg::Encode` disassembly; see doc 02):

| Offset | Field | Meaning |
|---:|---|---|
| `+0x00` | `u16 type` | wire opcode |
| `+0x02` | `u8 error` | underflow/error flag used to suppress repeated `Network message underflow (%hu,%u)` reports |
| `+0x04` | `u32 len` | payload length (for writers also current write cursor) |
| `+0x08` | `u32 cap` | allocated capacity |
| `+0x0c` | `u8 *data` | payload / inline buffer pointer |
| `+0x10` | aux pointer/size | auxiliary write/reply buffer |
| `+0x18` | inline buffer | embedded storage |
| `+0x41c..0x424` | aux state | compression/encode helpers |

Readers take `(ecx = Msg*, out_ptr, pos_ptr)` and update `*pos_ptr`; writers
take `(ecx = Msg*, value...)` and append at `data[len]`, growing the buffer
through `0x102b8f50` reserve/grow. On overflow the generic reader calls
`InternalBugPrinter("Network message underflow (%hu,%u)", type, len)` once and
clamps the cursor.

### 1.2 Reader primitives (corrected)

The helper addresses in `byondcore.dll` are:

| VA | Name | Encoding / semantics |
|---:|---|---|
| `0x102b88f0` | `read_u8` | 1 byte |
| `0x102b8940` | `read_bytes` | copies up to `n` bytes into caller buffer, returns bytes copied; clamps at payload end |
| `0x102b8980` | `read_u16` | 16-bit **little-endian** (delegates to `0x102518e0`) |
| `0x102b89e0` | `read_u30` | **15-bit-chunked 30-bit int**: reads `u16`; if high bit `0x8000` is set, reads a second `u16` and returns `(first & 0x7fff) | (second << 15)` |
| `0x102b8a90` | `read_vint` | **version-negotiated width**: if byte `0x1041bd30` is 0, reads `u16` (zero-extended); if nonzero, reads `u32` little-endian. Third stack argument is the cursor pointer. |
| `0x102b8b00` | `read_u32` | 32-bit little-endian (delegates to `0x10251960`) |
| `0x102b8b60` | `read_u64` | 64-bit little-endian (delegates to `0x10251a00`) |
| `0x102b8bc0` | `read_string_dm` | reads a NUL-terminated string from payload into a `DMString` (copy), advances by strlen+1 |
| `0x102b8e30` | `read_string_ptr` | returns pointer to NUL-terminated string inside payload, advances by strlen+1 |
| `0x102b8ee0` | `read_string_ptr_safe` | same in-place string, but returns the shared empty-string sentinel `0x104356dd` on underflow |
| `0x102b8c60` | string helper | string interning/decoding variant used by banner/pager handlers |
| `0x102b8c90`/`0x102b8d..` | other scalar helpers | additional fixed/int helpers used in specific handlers |

Additional low-level primitives in `0x102518e0`–`0x10251c20` show that the
codec also contains **big-endian u32** (`0x10251910`), **float32 LE**
(`0x102519b0`), and their writers; general game payloads observed use
little-endian for multi-byte scalars while the outer wire header is big-endian.

### 1.3 Writer primitives

| VA | Name | Semantics |
|---:|---|---|
| `0x102b9160` | `write_u8` | appends 1 byte at `data[len]`, increments `len` |
| `0x102b91d0` | `write_u16` | appends 16-bit little-endian (`0x10251b40`) |
| `0x102b92d0` | `write_u32` | appends 32-bit little-endian (`0x10251bb0`) |
| `0x102b9320` | `write_float` | appends float32 (`0x10251bf0`) |
| `0x102b95c0` | `write_string` | appends NUL-terminated string (`0x10251ae0`) |
| `0x102b9620` | `read_string_ptr` (alt) | same in-place NUL string reader used on the read side |
| `0x102b8f50` | `Msg::reserve` | grows payload buffer; caps/allocates with allocator hooks (`0x103a73cc`, etc.) |

### 1.4 Typed CID/value payload (`0x100464a0`)

Many server messages (stat lines, verb/Cid records, screen/map updates) encode
a **typed value/Cid** starting with a 1-byte tag. `0x100464a0` reads the tag,
maps tags 1..42 through byte table `0x1004676c` into 9 case handlers selected by
`0x10046748`, writes an 8-byte result (`Cid`, two dwords) at its output, and
advances the cursor. Valid tags (**Proven** from jump table/byte table):

| Tag | Handler VA | Additional payload | Terminus/call graph |
|---:|---:|---|---|
| 1 | `0x1004665d` | `u32` + `vint` | `0x10078840` / `0x10075570` (object/resource-like Cid) |
| 2 | `0x100465ae` | `vint` + optional `u16` (protocol ≥ 0x1bf/447) + `vint` | `0x10078b60` / `0x10075c50` |
| 3 | `0x1004654c` | `vint` + optional `u16` (≥ 0x1bf) + `vint` | `0x10078ad0` / `0x10075a40` |
| 4 | `0x10046610` | two `vint` | `0x10078810` / `0x1005d800` |
| 6 | `0x10046523` | NUL string via `0x102b8ee0` | `0x10253970` intern; `0x1007c4d0` → Cid (string-typed) |
| 12 | `0x10046709` | `u32` | sets Cid type byte `0x0d`, value = u32 |
| 15 | `0x100466a2` | protocol ≥ 0x1fb (507): `u16 count`, then `count` recursive tagged values | `0x10074970` base Cid; nested values consumed |
| 42 | `0x100464f5` | `u32` bit pattern read as float | `0x10069d50` → Cid (number-typed) |
| other | `0x10046732` | none | `0x10075ba0` default Cid |

Tag semantics above are named by likely value kind from call graph/tag
placement (**Inferred**); exact tag bytes, field sequences and version gates are
**Proven**.

---

## 2. Handshake and protocol feature negotiation

### 2.1 Server handshake parser (client side, `0x1003b570`)

The client parses the decrypted server handshake payload in this exact order:

1. `u32 server_version` → `0x1041bd70` (516 in observed run).
2. `u32 min_compat` → local (`490=0x1ea` observed).
3. `u8 field_a` → local `[ebp+0xb]` → stored in server-info `+0x7a` (`1` observed).
4. `u8 field_b` → local `[ebp-1]` → stored in server-info `+0x76` (`1` observed).
5. If `server_version < 0x1db (475)`, set connection flag `+0x55c = 1`.
6. If `server_version < 0x1c7 (455)`, default icon size 32×32, native icons off,
   `icon_size` fields 32, `0x200020`.
7. If `server_version >= 0x15b (347)`: set state byte `+0x16 = 2`; set
   `+0x18 = min(server_version, 0x204 (516))`.
8. Clear legacy encoding flag `0x1043370d = 0`. If `server_version >= 0x1b1 (433)`:
   read `u8 field_c` into `0x1041bd30` (`1` observed); if bit `0x02` is set,
   clear it (`&= 0xfd`) and set `0x1043370d = 1`.
9. Read key-delta `u32` values in a loop while the predicate
   `((delta + 0x7fbf6400 + 0x01fdff2f) & 0x4008000) != 0`; accumulate into
   session key `[conn+0x10]` (existing doc 05).
10. Read padding2 `u32` values while `((value - 0x0820c01d + 0xfffbf700) &
    0x402000) != 0`.
11. Set flag `+0x55e = 1`. If `server_version < 0x1a5 (421)` and guest-login
    condition applies, invoke guest-login flow; otherwise call `0x1003c6d0`
    (connection continue/ready).

Thus the observed three `1` bytes in the server handshake are **not all
padding**: the first two land in server-info bytes `+0x7a`/`+0x76`, and the
third (`0x1041bd30`) controls `read_vint` width and legacy encoding bit. In
observed 516 sessions it is `1`, so all `read_vint` fields are 4-byte little
endian; pre-433 servers have no third byte and `0x1041bd30` remains 0 (2-byte
`vint`).

### 2.2 Client handshake generator (`0x10039270`)

Unchanged from doc 05: plaintext frame type `0x0001` with `u32 516`,
`u32 276`, masked random key `K - 0x1140204`, `u16 initial_seq`, `u32 1692`,
`f32 -6.0` (observed `000100160402000014010000136e3d16f3f39c0600000000c0c0`).
Client state is moved to connected/loading and server reply enables features
by version thresholds (`347, 413, 421, 433, 455, 475, 490, 516`).

### 2.3 Version-dependent message parsing thresholds found in handlers

**Proven** comparisons across `Cmsg` handlers (decimal in parentheses):

- `0x125 (293)`: extra flags byte in stat update (`0x6a`).
- `0x132 (306)`, `0x135 (309)` in string/banner messages.
- `0x137 (311)`: `0x21` adds flag bit `0x20` for older clients.
- `0x13e (318)` in `Cid` record parsing.
- `0x155 (341)` in `0x07`/map-state parsing; `0x16a (362)` in `0x72`.
- `0x1bf (447)`: extra `u16` in typed Cid tags 2/3; stat-location parsing.
- `0x1c7 (455)`: `0x100461a0` extra u16 field; feature gating.
- `0x1ca (458)`, `0x1cf (463)`: map/selection fields in `0x3e`/`0x07`.
- `0x1db (475)`: pre-475 connection flag.
- `0x1ee (494)`, `0x1fb (507)`: Cid list tag15 support; extra fields.
- `0x1fc (508)`: u16 extra fields in `0x26` Cid record.
- `0x1fe (510)`, `0x1ff (511)`, `0x200 (512)`: `0x26`/stat/map optional fields
  and `0x33` extra parse branch.
- `0x202 (514)`: `MouseParams::ParamString` separates `button=` from held flags;
  extra fields in map/view/object updates.
- `server_build >= 0x611 (1553)`: extra byte in `0x07` map/state parse.

---

## 3. Server → client messages: decoded observed schemas

The minimal-world bootstrap sequence is 23 messages after handshake. Below are
the exact structures read by each handler helper and what the observed bytes
mean. "Observed" fields are from `evidence/decoded-session.md`.

### 3.1 Opcode `0x3b` — server configuration / capabilities (`0x10043440`)

Read order (**Proven**):

| # | Field | Meaning / observed value |
|---:|---|---|
| 1 | `u8` → `0x1041bd42` | feature/flag byte (`0x00`) |
| 2 | `u8` → `0x1041bd43` | feature/flag byte (`0x00`) |
| 3 | `u8` → local | (`0x01`) passed to `0x10083840`/`0x1001d7b0` family |
| 4 | `u8` → local | (`0x00`) used with `0x10083860` |
| 5 | `u8` → local | (`0x00`) used with `0x1001d7b0` |
| 6 | `u8` → local | (`0x01`) used with `0x10087690` |
| 7 | `u8` → `0x1040e006` | inverted boolean (`0 → 1`) |
| 8 | `u8` → `0x1041bd33` | flag (`0x00`) |
| 9 | `vint` → `0x1040e008` | observed `0` |
| 10 | `u32 flags` → `0x1041bdec` | if negative, an additional `u32` is read to `0x1041bdf0`; observed `0x00002340` (flags: model/default capability bits) |
| 11 | **flags derived from #10**: bit21→`0x1041bd46`, bit22→`0x1041bd47`, bit23→`0x1041bd4a`, bit25→`0x1041bd4e`, bit14→`0x100156c0`, bit20 inverted → `0x1040e005` and `0x1004c210`, bit27→`[client+0x220]`, bit28 inverted → local; byte `0x1041bdef` bit0→`0x1041bd4b`; low bits of `0x1041bdf0`→`0x1041bd4f`/`0x1041bd52` |
| 12 | optional `u16` → server-info+`0x78` | observed `0x0204` (516 = server version) |
| 13 | optional `u16` → local `[ebp-0x28]` | observed `0x01ea` (490 = minimum version) |
| 14 | optional `u8` → server-info+`0x74` | `0x00` |
| 15 | optional `u8` → server-info+`0x75` | `0x00` |
| 16 | optional string `[ebp-0x18]` | observed empty (`0x00`); if nonempty and not `"127.0.0.1"`, becomes WebRSC/skin host URL and calls `0x1008dd60` |
| 17 | optional string → `[client+0x218]` | observed `"Commands"` (command/skin asset path/name) |
| 18 | optional `u8` → `0x1040e00e` | observed `0xff` |
| 19 | optional `u32` → `0x1041bd74` | observed `0x69c` (1692 = server build) |
| 20 | optional `u32` → server-info+`0x6c` | observed `0x204` (516 = version) |

After parsing, the handler applies flags through `0x10083840`/`0x10083820`/
`0x10083880`/`0x10083860`/`0x1001d7b0`/`0x10087690` and sets dirty flags.
This is the richest bootstrap capability/version message.

### 3.2 Opcode `0x72` — world/connection metadata (`0x10045710`)

Fields read (**Proven**), observed values from payload #10:

| # | Field | Observed | Notes |
|---:|---|---|---|
| 1 | string `s1` | `"SpecProbe"` | world name |
| 2 | string `s2` | `"SR"` | 2-letter tag/server type |
| 3 | optional string `s3` | `""` | present if more bytes |
| 4 | optional `u32` | `0` | |
| 5 | optional `u32` | `0` | |
| 6 | optional `u32` | `0x0ae5f511` | world/session unique id or timestamp-like value |
| 7 | optional `u8` | `0x01` | inverted boolean (`edi = (byte==0)` → 0) |
| 8 | optional string | `""` | |
| 9 | optional `u8` | `0x00` | stored in `edi` |
| 10 | optional string | `"default"` | default/interface/URL label |
| 11 | optional `u32` | `516` | protocol version |
| 12 | optional `u32` | `2` | accepted if `<3` |
| 13 | optional `u32` | `1` | accepted if `<10`, otherwise 0 |
| 14 | optional string | `"4a4155725e48516e805b36783dd2ef7b"` | 32-hex world/hub/instance ID; nonempty also triggers install URL setup |
| 15 | optional `u32` | `516` | second version/build field |

The handler then calls `0x100801a0` with 14 arguments assembled from these
fields (world name, tag, strings, IDs, version, flags, local-address/install
URL) to initialize the client/server connection or hub/install metadata. The
first two strings/32-hex ID are also rendered in the client URL/status.

### 3.3 Opcode `0x6a` — statpanel and stat-line update (`0x10044f60`)

Read order (**Proven**):

1. `u8 flags`.
2. If protocol `>= 0x125 (293)`: optional `u8 flags2` (passed to `StartStatUpdate`).
3. If `flags & 0x01`: `FreeStats()` then read typed Cid (`0x100464a0`) and call
   `DSStat::StatCidIs(cid)`.
4. If `flags & 0x02`: capture current panel name; read `u16 count`; if zero
   `FreeStatPanels()`, else read `count` records of `(string panel_name,
   u16 index, u16 total)` via `AddStatPanel(name, index, total)`; then
   `RestoreCurrentPanel(oldName)`.
5. If `flags & 0x04`: read `u16 index` → `CurStatPanelIs(index)`.
6. If `flags & 0x08`: read typed Cid → `StatLocIs(cid)`.
7. Call `StartStatUpdate(flags2)`; if false, stop.
8. If `flags & 0x10`: read `u16 index` → `CurStatPanelIs(index)`.
9. If `flags & 0x20`: read typed Cid → `StatLocIs(cid)`.
10. Read `u16 stat_count`; loop `stat_count` times:
    - read string (interned via `0x10253970`),
    - read typed Cid via `0x100464a0`,
    - read `u16 icon/id`,
    - call `AddStat(name, value?, cid, icon)` (exported
      `DSStat::AddStat(char const*, char const*, Cid, unsigned short)`; exact
      assignment of string/Cid components is inferred from call setup).
11. Read `u16 delete_count`; loop reading `u16` IDs → `DelStat(id)`.
12. Call `RefreshStats()` and `StopStatUpdate()`.

Observed payloads:
- `#3` `04 00 00 00 00 00 00 00`: flags `0x04`, flags2 `0`, panel index 0,
  remaining fields/refresh.
- `#21` `01 01 03 00 00 00 00 01 00 02 00 00 00 00 00 00 00`: flags `0x01`
  (reset stats/StatCidIs), flags2 `1`, typed Cid tag `3` record, then
  update/termination fields.

### 3.4 Opcode `0xef` — skin information (`0x1003eb85`)

Reads `u32`, NUL string, `u16`, then invokes the DungClient host virtual at
slot `0xcc` — identified from the vtable as
`DungClient::SkinInfo_CIO(unsigned long, char const *, unsigned short)`.
Observed `ff ff ff ff 00 00 00`: skin id/CRC `0xffffffff`, empty skin
name/path, version/flags `0` (use default skin). **Proven** signature from
vtable slot + exact export.

### 3.5 Opcode `0x37` — server timing/tick precision (`0x10040c9c`)

- Reads `u32 a` (observed 100), optional `u32 b` (observed 100; default `a`).
- Stores `a` in `0x1040e4b8`, `b` in `0x1040e4c0`; if `b==0`, uses `a`.
- Computes `ratio = b/a` (`0x1040e4d0`), `deltas` into `0x1040e4c4/0x1040e4c8`
  (with min 1), tick-lag counts `x*1000`, capped at `0x186a0` (100000), and
  calls `TimeLib::SetPrecision(value)`.
- **Interpretation**: proportion/precision timing parameters (`tick_lag` /
  clock scaling). Observed `100,100` = 1:1 normal timing.

### 3.6 Opcode `0xc8` — icon size / native icon flags (`0x1003ea4b`)

Reads:
1. `u16 size_x` → `0x1041c8f0` (default 32 if 0)
2. `u16 size_y` → `0x1041bde0` (default 32 if 0)
3. `u16 z_or_flags` → low 15 bits as `0x1041bde8`; bit15 inverted stored
   `0x1041bd96` (native icons flag). Calls `setIconSize(x,y)`,
   `setNativeIcons(flag)`, `0x10083800(x,y,z)`.
Observed `20 00 20 00 00 00`: 32×32×0, native flag true? bit15=0 → inverted
`0x1041bd96=1`, native icons enabled.

### 3.7 Opcode `0x3e` (and helper used by `0x61`/`0x12`/`0x14`) — map dimensions/view geometry (`0x10048710` / `0x100478b0`)

`0x3e` read order (**Proven**):
1. `u16 map_dim_x` → `0x1041bd44`
2. `u16 map_dim_y` → `0x1041bd48`
3. `u16 view_x` → `0x1041bd4c`
4. `u16 view_y` → `0x1041bd50`
5. `u16 visible_origin_x` → `0x1041c928`
6. `u16 visible_origin_y` → `0x1041c92a`
7. Optional if remaining: `u16`/`u16` override of those two
8. Optional if remaining: four `u16` into `0x1040e018..0x1040e01e` (default
   `1,1,1,1`).

When changed, updates Cid/icon bounds (`0x1004c530`/`0x10062010` paths) and
sets dirty flags. Observed 12 `u16`: `0,0, 1,1, 2,2, 0,0, 1,1, 1,1` — the
first pair matches empty world map dimensions in the probe, followed by view
and origin/min bounds.

`0x61` and `0x12`/`0x14` use `0x100478b0`:
- Reads `u16 origin_x`, `u16 origin_y`, `u16 origin_z` into
  `0x1041bd54/58/5c`, computes visible tile rectangle from map/view dims into
  `0x1041d398/39c/3a0/3a4`.
- Then reads optional per-visible-tile entries until payload end:
  - `vint cid` (special sentinel `0xffff`/`0xfffe` depending width triggers a
    following `u8` flag),
  - or a `u8` value; entries update tile records/Cids via `0x1007cfc0`.
- `0x61` first calls `0x10061620` (reset map/stat state), whereas
  `0x12`/`0x14` reuse current state; `0x61` is likely full map refresh and
  `0x12`/`0x14` incremental map tile updates (**Inferred** from helper).

### 3.8 Opcode `0xaf` — host callback with two strings (`0x100438c0` → `0x10077410`)

Payload is NUL string `s1`, optional NUL string `s2`, optional `u16 value`.
Calls `DungClient` vtable slot `0xd0` through `0x10077410(s1,s2,value)` (host
UI callback; slot has no unique export name in the base vtable). If the
message is empty (`len==0`), calls `0x10077410(NULL,NULL,0)`. If `value != 0`,
sets a client flag and triggers a virtual notification. Observed `00 00 00 00`
= empty string1, empty string2, value `0`.

### 3.9 Opcode `0x38` — pointer/drag-drop state (`0x10040dff` → `0x100749b0`)

Reads:
- `vint cid` → `0x1041bd80` (hovered/dragged object Cid; observed 0)
- optional `u16` ×4 → `0x1041c9e4..0x1041c9ea` (over/drag/drop pixel/tile
  offsets; observed 12 zero bytes)

Calls `0x100749b0`, which looks up the Cid object and its parent/pointer
fields, builds GUI parameter strings for `""`, `"over"`, `"drag"`, `"drop"`,
`"all"` using `0x1006add0`, and invokes DungClient vtable slot `0x180`
(host pointer/cursor update callback). Sets dirty flags `0x01` and redraw.
**Interpretation**: updates mouse cursor/drag/drop visual hints and object
under pointer.

### 3.10 Opcode `0x71` — initial world/client state scalar (`0x1003ee55` → `0x100167d0`)

Reads one `vint` (observed `0`) and passes it to `0x100167d0`:
- stores in `0x1041bda8` (initial/current map/eye/player anchor Cid or id),
- calls `0x10078a50(value,0,0)` (Cid default/reset path),
- resets stat/client state; if global connection state `0x1041bd28 == 0xf`,
  moves it to `3`, calls `0x1001d900(3)`, refreshes stat defaults, invokes
  `0x10006e00`/`0x1004d5b0`/`0x10019a60`/`0x1001d410` UI reset paths.
Honors dirty flags `0x4`/client redraw. Likely signals **world/player ready**
and sets initial anchor/eye id (Inferred name; exact value in probe 0).

### 3.11 Opcode `0x21` — screen/map state composite (`0x1004b350`)

Read order (**Proven**):
1. `u8 flags`:
   - bit0: calls `0x10061430`, `0x10061620`, `0x100615a0` (reset map/dirty
     tracking state)
   - bit1: reads two `u8` into `[client+0x221]` and `[client+0x222]` (client
     option/visibility bytes)
2. `u8 mode` (signed): if high bit set (`mode < 0`), reads `u32 value`; else
   value = low 7/unsigned byte. If protocol `<0x137`, ORs `0x20`. Stores to
   `[client+0x21c]`; if changed sets dirty bit `0x01`/`0x4e` handling.
3. typed Cid via `0x100464a0` → local Cid structs.
4. `u16 count1`; loop `count1` × `vint id`: `0x1004c530` + `0x1005f910`
   (compare/update against current stat/eye Cid).
5. `u16 count2`; loop `count2` × (`vint id1`, `vint id2`): `0x10078ad0`.

Observed `#17` 21 bytes `03 02 00 80 00 80 00 00 00 00 00 01 00 00 00 00 00 02 00 00 00`:
flags `0x03` (reset + two client option bytes `0x02,0x00`), then mode/fields
and two Cid lists (one single-id list, one pair-id list). This message carries
HUD/screen-object or visibility/control setup for the local player.

### 3.12 Opcodes `0x33` / `0x35` — Cid movement/link update with kind tag (`0x1003f25b` / `0x1003f3ad`)

Both read:
1. `vint id1`
2. `vint id2`
3. `u8 kind`
4. `u32 delta/flags`
Then call `0x10042450(kind, flags)` (kind dispatch to coordinate/position
conversion) and:
- `0x33`: `0x10061680(id1, 64-bit result)`, `0x10078680(id2)`; if protocol
  `>=0x200`, reads additional trailing records from the message and applies
  them.
- `0x35`: `0x10063010(id1, id2, 64-bit result)`.
`0x10063010` indexes the Cid/object table at `0x1041d3f0` and stores
Cid/position/visual fields, marking transitions dirty; `0x10078680` invalidates
a Cid. **Interpretation**: object move/appearance/position Cid updates
(Inferred for exact field semantics; field/parse order proven).

### 3.13 Opcodes `0x66`, `0x68`, `0x20`, `0x22` — map/turf/icon batch updates

- `0x66` (`0x1003f6a9`): loops over `view_y` × `view_x` tiles, skips tiles
  outside visible rect, computes world coords, reads per-tile
  `vint`/optional `u8` entries; handles map tile changes.
- `0x68` (`0x1003ffc8`): reads `vint count/id`, fetches an array object via
  `0x1006ac70` or creates via `0x1005ba80`, sets `u16` count, allocates
  `u32[count]`, reads `count` `vint` entries; if bit `0x4` set, updates all
  entries (`0x10078680`). Likely map/icon/turf ID list update.
- `0x20` (`0x1003f497`): when map dirty flag set, walks visible grid updating
  tile/Cid cache; then reads optional `u16 count` and `count` pairs of `vint`s,
  applies via `0x10078810`; ends `0x1007c560`.
- `0x22` (`0x1003f8bd`): reads `u16 count` of `vint` records; for each,
  decodes/gets Cid bounds (`0x1004c530`/`0x10075c50`) and compares to current
  DSStat Cid; reads second `u16 count` of `(vint, vint)` pairs into an array;
  then `0x1007c560` and marks dirty. Likely map-object/appearance list batch.

### 3.14 Opcode `0x26` — Cid/atom appearance record (`0x100467a0`)

The helper `0x100467a0` is a 59-read parser for a Cid/atom/appearance update.
It is heavily version-gated and begins:

1. `vint cid` (`0x1006afa0` lookup existing Cid, else `0x1005bb50` create).
2. Optional records with strings (`strDM`/`str`), versioned IDs, u16/u32
   coordinates/offsets, flags, and optional appearance/filter/particle data.
3. Fields seen in its read order include names/labels (strings), icon state/
   appearance strings, `u16`/`u32` Cid or icon references, `u8` flags,
   optional `FilterChain`/particle blocks (`AllocShared`, `FilterChain::operator=`
   calls appear in this path), pointer/mouse fields ending with
   `0x10078680`/`0x100749b0`/`0x1001d762` dirty handling.

The observed two `0x26` messages are the Guest client Cid (`"Guest-4055623708"`,
class `"client"`) and the local `client` object Cid, with minimal appearance
fields (no icon). The first Cid helper call (after record parse) marks dirty
`0x40`; both are bootstrap object definitions.

### 3.15 Opcode `0x11` — verb/command registration (`0x10047f40`)

Helper reads (**Proven**):
1. `vint` (width selected by `0x1043370d`, likely command/verb count or ID;
   observed first u16/byte `0x0001`)
2. string `s1`
3. string `s2`
4. string `s3`
5. `u8`, `u8`, `u8 flags`
6. if `flags & 0x80`: `u32` + `u8`
7. further `u8`/`u32`/`u16` fields for argument types, visibility/category,
   and defaults.
It updates `DSStat::VerbsExist(int)` and command/verb metadata. Observed
`01 00 68 65 6c 6c 6f 00 00 00 ff 00 04 00` parses as count/id `1`, name
`"hello"`, two empty strings, flags/arg-type bytes (`00 00 ff`), etc.

### 3.16 Opcode `0x18` — Cid cleanup/update list (`0x1003ff61`)

Calls `0x100613d0` (clears pending Cid-add array); while bytes remain reads
`vint id` (repeated), calls `0x1005ba00(id)` (append id to pending free/update
array) and `0x10078a50(id,0,0)`; finally sets dirty flag `4`. Empty payload in
observed bootstrap.

### 3.17 Opcode `0x09`, `0x07`, `0x0a`, `0xef`, `0x34`, `0xe2`, `0x62`, `0x92`

- `0x09` (`0x1003fb29`): reads two `vint`s; looks up/creates object via
  `0x1005c1f0(id,0,second)` and clears flag bits `~6` (`& ~6` at `+0xa4`),
  then sets dirty `4`. Observed payload contains `0`, `2`, `0` bytes; likely
  control flag/object state update.
- `0x07` (`0x10048a00`): reads `u8 flags` with optional blocks:
  - bit0 clears `0x1041bd8c`; bit1 `u16` pairs (x/y bounds/offset);
  - bit2/bit4 further `u16` pairs and optional client/stat/eye fields;
  - later fields include `u32` timestamps/IDs, strings, byte flags, and arrays
    controlled by protocol version; updates DSStat/map state (`GetCurStatCid`,
    `RefreshStatButtons`).
  Observed 12 zero bytes = flags 0 + zero padding/state values.
- `0x0a` (`0x1003fb99`): helper `0x100483a0` (no payload) + dirty `0x20`.
- `0x34` (`0x1003f20f`): reads `vint` → `0x10062600` (timing/counter update).
- `0xe2` (`0x1003ec15`): reads `u16` (simple counter/limit update).
- `0x62` (`0x1003eeba`): reads three strings, version-dependent `u32`, `u16`,
  `u8/u8`, optional `u32`; uses StringEditor to build text (banner/system
  message).
- `0x92` (`0x1003efdb`): reads `u32`, two strings, `u16 count`, then optional
  strings/records; text/list update (probably topic/hub/link data).
- `0x61` uses `0x10061620` + `0x100478b0` (see map geometry §3.7).
- `0x3e`/`0x12`/`0x14` map geometry/update group.
- `0x16` (`0x1003feb9`): literally jumps to epilogue with no payload parse
  (no-op/handled elsewhere).
- `0xcd` (`0x1003f89e`): no payload; calls `0x1007c560` (flush/compact Cid
  display lists and stat/icon references) and sets global `0x1040e00d=1`.
- `0x8d` (`0x1003ea18`): no payload; appends zero byte to message buffer,
  reads an in-place string at offset 0, calls `0x10076a50(0,str,2)`
  (client-side string/GUI callback).
- `0x0e` (`0x100400fe` → `0x10042f60`): optional records of `(u32 id, u8 kind)`
  for resource/cache/list sync; empty payload triggers client virtual
  notification through virtual slot `+0x1a4` (argument 0) and initialization of cache counters. In
  observed bootstrap payload is empty.

### 3.18 Observed bootstrap order and domain map

| # | Opcode | Domain | Summary |
|---:|---:|---|---|
| 0 | `0x3b` | config | server feature flags, versions 516/490, build 1692, command/skin string, flags |
| 1 | `0xef` | skin | SkinInfo_CIO(0xffffffff,"",0) use default skin |
| 2 | `0x0e` | resources | empty resource/cache sync trigger |
| 3 | `0x6a` | stat | stat update flags 0x04, panel 0 |
| 4 | `0xcd` | map/display | flush display lists, mark map ready |
| 5 | `0x37` | timing | 100/100 timing ratio → SetPrecision |
| 6 | `0xc8` | world | icon size 32×32, native icons |
| 7 | `0x3e` | world/map | map dimensions/view geometry |
| 8 | `0x8d` | UI | empty trigger → string callback |
| 9 | `0xaf` | UI | host callback("", "", 0) |
| 10 | `0x72` | connection/world | world name SpecProbe, SR tag, world ID, default, 32-hex ID, v516 |
| 11 | `0x71` | world state | scalar 0 → initial anchor/ready transition |
| 12 | `0x11` | verbs | verb `hello` registration |
| 13 | `0x26` | Cid/appearance | Guest-... client atom record |
| 14 | `0x09` | state | object/control state update |
| 15 | `0x26` | Cid/appearance | `client` atom record |
| 16 | `0x38` | input/cursor | pointer/drag state (cid 0, zero offsets) |
| 17 | `0x21` | screen/map | flags 0x03, option bytes, Cid lists |
| 18 | `0x07` | map/stat | flags 0 + zeroed state |
| 19 | `0x09` | state | second state update |
| 20 | `0x18` | Cid cleanup | empty Cid cleanup list |
| 21 | `0x6a` | stat | flags 0x01/0x01, typed Cid, stat lines |

---

## 4. Client → server messages and server handlers

### 4.1 Phase state machine

**Proven** from `slink.cpp`/dispatch disassembly and live transcript:

- **Phase 0** (`0x101e0200`): pre-auth setup. Accepts opcode `0x2e`
  (`0x101b6a70`: IP/port helper), `0x83` (client setup), `0x100` (other setup);
  other types go to cleanup/queue helper `0x101ca900`/`0x101dff60`. Message
  `0x100`/`0x83` include version/build/client OS and resource/cache list setup;
  phase 0 contains many writer helpers for handshake/replies.
- **Phase 1**: accepts `0x1a` (`0x101d4820`); other messages go to
  `0x101ca900` cleanup. `0x1a` reads:
  1. `u16` (protocol/version field, observed 0?),
  2. string (key/account/guest login info; observed random 40-byte token blob
     in plaintext after fields? Actually observed payload starts `00 00 7e cc
     5a 2e ...`; helper reads string(s), u8(s), u32 fields),
  3. multiple strings (`strptr2`) for login key/guest/account fields,
  4. `u8` flags (including auth/Steam/guest),
  5. `u32`/`u8` fields for build/version/hub info.
  It emits `BYOND Error: unexpected key message from %s` / `blank key message`,
  logs guest login (`Guest%s`, `Guest-...`), checks `SteamLogins`/`steam`,
  and sets up client connection state. Exact field layout is version-gated;
  observed 47-byte payload includes a 40-byte opaque auth/session value.
- **Phase 2** (`0x101da1f0`): main world link. Dispatches opcodes `0x02..0xf5`
  through byte table `0x101db548` / jump table `0x101db490`; handles
  `0xfc`,`0xfd`,`0x100`,`0x101` via explicit branches; all others log
  `Unexpected message %hu,%u` and build a type-2 error/close reply then invoke
  connection cleanup (`0x101c47d0`, `0x101ca900`).

### 4.2 Active phase-2 opcodes and handler graph

From [`appendices/opcode-semantics.md`](appendices/opcode-semantics.md)
(**Proven** addresses and direct read signatures). High-level assignments
(Inferred where only callee graph is known):

| Opcode(s) | Handler | Read signature | Probable domain / key calls |
|---:|---:|---|---|
| `0x02` | `0x101da751` | — | client setup/ack; `0x101cb820`, `0x101d42d0` |
| `0x03` | `0x101da9f2` | — | mouse click? `0x101ca720`/`0x101ca760` (command forward) |
| `0x04` | `0x101daa08` | `u32` | click/command payload; `0x101e6130` |
| `0x05` | `0x101dac86` | `u32` | mouse/command; `0x101e7500` |
| `0x0b` | `0x101dab42` | `u32` | observed bootstrap query `0`; `0x101e6130` |
| `0x0c` | `0x101dac39` | `u32` | `0x101e1b80` |
| `0x0d` | `0x101dae48` | `u16`, `u16` | observed `0x007f`; settings/query handler (uses `Msg` reply writer) |
| `0x10` | `0x101daddd` | — | `0x101d5dd0` |
| `0x16` | `0x101daed0` | — | connection/control; `0x101cb820` + Msg |
| `0x17` | `0x101daf30` | `u16` | parameter/query; `0x101cad80` |
| `0x19` | `0x101dafa5` | — | observed ack/request; `0x101ef480`, `0x1024d850`, `0x10202e00`, `0x10125ac0..bf0` |
| `0x1d` | `0x101db17b` | — | `0x101cb820`, `0x101d2570`, `0x101e4870` |
| `0x1e` | `0x101db064` | — | `0x101cb930` |
| `0x23` | `0x101dac0e` | `u32` | `0x101e1b80` |
| `0x2a` | `0x101db1ab` | — | config/admin query (`GetConfig`, `0x1022a1c0`) |
| `0x2d` | `0x101dade9` | `u32`, `str` | command/verb text? `0x1015c620` |
| `0x39` | `0x101da9d5` | — | `0x101d3e10` |
| `0x3a` | `0x101db280` | string | `0x10133c10`, `0x101ef480`, `0x1024d690` |
| `0x3c` | `0x101da328` | — | `0x101d4060` |
| `0x3d` | `0x101dacac` | `u32` | `0x101e7500` |
| `0x3f` | `0x101da9b8` | — | `0x101d2fa0` |
| `0x5f` | `0x101da6c1` | `u16`, `u32` | `0x1016b630`, `0x10249a00` |
| `0x62` | `0x101da48b` | `u32` | `0x101d9680`, `0x1016f8d0` |
| `0x63` | `0x101da5cd` | `str`, `u32`, `u32` | `0x1016c2e0` |
| `0x64` | `0x101da647` | `str`, `u32`, `u32` | `0x1016c3b0` |
| `0x67` | `0x101daa2e` | `u32` + more | large state/command record; `0x10203b40`, `0x101e1b80` |
| `0x69` | `0x101da430` | `u8` | `0x101ca720`/`760` |
| `0x6a` | `0x101da3bd` | `u8`, `u32` | `0x101d23a0`, `0x101ea340` |
| `0x6b` | `0x101da424` | — | `0x101d6650` |
| `0x73` | `0x101dab8a` | `u32` | `0x1010ece0`, `0x1024d690` |
| `0x77` | `0x101da283` | string + writers | text/command reply path |
| `0x78` | `0x101da334` | — | `0x10200980`, `0x101ea340` |
| `0x7c` | `0x101da901` | `u32` + `u8` + string | `0x1015c7b0` |
| `0x81` | `0x101da876` | string | `0x101cebf0`, `0x101ef480` |
| `0x85` | `0x101dacf4` | `u32` + more | large record; `0x101fed30`/`50`, `0x101e1b80` |
| `0x8f` | `0x101daefa` | — | `0x101cad80` + `0x101c47d0` |
| `0x90` | `0x101db473` | — | shared epilogue (no-op return) |
| `0x92` | `0x101da4fa` | `u32`, string | `0x101ef460`, `0x1024d690`, `0x101302d0` |
| `0x9b` | `0x101db072` | `u32`, `u8` + strings | `0x1016b5c0`/`0x1016b630`, StringEditor etc. |
| `0xa9` | `0x101da55e` | string, `u32` | `0x10182950` |
| `0xb5` | `0x101db244` | — | `0x101d5490` |
| `0xb7` | `0x101db272` | — | observed empty trigger → `0x101df1e0` (world/visibility/memory info) |
| `0xd1`, `0xd7`, `0xf5` | `0x101da795`/`7ef`/`831` | — | `0x101a6c30`/`0x101a7100`/`0x101a6d80` (control/state helpers) |
| `0xfc` | `0x101db368` | `u16`, `u16`, `u32` | `0x10168490` (index/range/data update) |
| `0xfd` | `0x101db457` | — | `0x101d5790` (outside-table path) |
| `0x100` | `0x101db460` | — | `0x101dff60` (setup/other) |
| `0x101` | `0x101db469` | — | `0x101d5a40` |

The observed minimal phase-2 messages are:
- `0xb7` empty (trigger),
- `0x0b` `u32 0` (query/command),
- `0x0d` `u16 127` (setting/query),
- `0x19` empty (ack/request).
The server handler `0x101dab42` (`0x0b`) and `0x101dae48` (`0x0d`) both route
through `0x101e6130` / `0x101cb820` command dispatch; `0x0d` additionally
writes a `u16` reply through a new Msg (`0x102b91d0`), which matches its
request/reply role.

### 4.3 Client command dispatch (`clink.cpp` / `Cmsg` fast path)

The fast path at `0x1003ac70` intercepts handshake/link messages (`1`,
`28/31/40`, `55`, `157/158`) before the general opcode switch. Observed
client-to-server message types are `0x1a` (phase1 join with 40-byte random
token), `0xb7` (empty), `0x0b` (u32 0), `0x0d` (u16 127), `0x19` (empty).
`0x16` is also observed once on a shutdown path (handler at client side is a
no-op).

### 4.4 Resource/file transfer messages

The generic transfer path uses message wrappers `0xa0` (large message header)
and `0xa1`/`0xe4` (compressed variants), page chunk size `0x7fe00`
(524,288 bytes), and fields `packet_num`, `max`, `pid`, `crc`, download list.
Strings from `byondcore`: `Unexpected file transmission (packet_num = %u
(expected = %u),max=%lu,pid=%d)`, `Missing download data: %u/%u (%u,%u)`,
`Lost crc`, `Cannot open %s`, `Failed to add upload file to cache`,
`Possible denial of service attempt from %s`, `File error %d (%s):
%s (current directory is %s)`. `0xc2` (`0x1003ec81`) handles membership
banner text with `<refer:%08x>`/`<delay>` markers; `0x79` handles
`BYOND.world.` URL/status data; `0x1e` handles `Reconnecting...` state.

---

## 5. What is proven vs inferred

- **Proven**: reader/writer primitive semantics and addresses; handshake field
  order and all version thresholds listed; 0x1041bd30 width/legacy flag;
  0x3b, 0x72, 0x6a, 0xef, 0x37, 0xc8, 0x3e, 0x61/12/14, 0xaf, 0x38, 0x71,
  0x21, 0x33/0x35, 0x26 general field reads, 0x11 verb record structure,
  0x18/0x09/0x07/0x20/0x22/0x66/0x68 parse order; typed Cid tags 1/2/3/4/6/12/15/42;
  server phase2 dispatch including outside-table opcodes 0xfc/0xfd/0x100/0x101
  and default error reply; all handler addresses and callee graphs.
- **Inferred**: human-readable names for individual bootstrap fields where
  the client stores them in unnamed globals (e.g., world ID, flags meaning);
  exact semantic role of several unobserved client/server opcodes inferred
  from callee domains; whether `0x61` vs `0x12`/`0x14` is full vs incremental
  map refresh (handler reset behavior supports full vs incremental).
- **Unknown**: exact grammar of every optional Cid/appearance sub-record in
  `0x26` beyond the read sequence and version gates (59-read parser not
  individually traced to every internal field); exact meaning of all 20 `0x3b`
  flag bits beyond which globals they populate.
