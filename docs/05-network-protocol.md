# 05 — Network protocol

## 1. Transport and protocol sniffing

The world server listens on a TCP port (`DungServer::OpenServerPort` → `SocketLib` /
Winsock). The same port accepts multiple client dialects; the server sniffs the first
bytes (proven by `net/clisock.cpp`/`srvsock.cpp` state machine, addresses
`0x102a7030` server-side read loop and `0x101be630` server link loop):

| First bytes | Protocol |
|---|---|
| `00 01 00 xx ...` (type 1) | BYOND binary protocol handshake |
| `3C` (`<`) | Flash socket policy / HTTP-like text (`<policy-file-request/>`, `<cross-domain-policy>`) |
| `GET ` (4 bytes) | HTTP/1.1 (including `Range`, `Origin`, `Sec-WebSocket-Key`, `101 Switching Protocols`, gzip encoding) |
| `0xFF` | Telnet option negotiation (`IAC`), line based mode |
| `0xFE 0xFE` | Special binary/telnet prefix path detected by the sniffing state machine |
| `0x08 0x08` | Binary framing mode branch in the same sniffing state machine |

Observed game traffic uses only the BYOND binary protocol on TCP; the Pager/Hub link
(`dtclink.cpp`) uses the same message container/cipher primitives over HTTP(S)/TCP to
`hub.byond.com` / `secure.byond.com`.

## 2. Binary framing

### 2.1 Handshake frames (type 1)

The handshake request from client to server has a normal 4-byte header and **no**
sequence prefix; its payload is plaintext (no cipher checksum byte):

```text
Client -> Server:
  u16 type_be = 0x0001
  u16 len_be  = 0x0016 (22)
  payload[22] = plaintext handshake request
```

The server handshake reply has type 1 and is encrypted with the initial key `K`
(so `len` includes the 1-byte cipher checksum):

```text
Server -> Client:
  u16 type_be = 0x0001
  u16 len_be  = plaintext_len + 1
  payload[len] = cipher(server_handshake_plaintext, K)
```

### 2.2 Session frames (after type 1)

- **Client → server** (observed, validated by server sequence check):

```text
  u16 seq_be      rolling sequence number
  u16 type_be     message type
  u16 len_be      encrypted payload length (plaintext length + 1)
  u8  payload[len]
```

- **Server → client** (observed):

```text
  u16 type_be     message type
  u16 len_be      encrypted payload length (plaintext length + 1)
  u8  payload[len]
```

No sequence prefix is sent server→client; only client→server messages carry `seq`.
This asymmetry is proven both by the captured byte streams and by the `0x102a69e0`
sequence generator/validator call sites (`ClientSocket` send prepends sequence; server
receive expects/validates it).

### 2.3 Size limits and large-message wrapper

- Maximum decoded message size checks: `0x100000` (1 MiB) in the compressed-message
  decoder (`0x102b98f0`), `0x1000000` (16 MiB) in the client socket parser/compressor
  (`0x102a7b1a`, `0x102b9810`). Oversize messages log `Big message %hu,%u received,
  shutting down` and terminate the connection.
- Normal header is `type u16 BE + len u16 BE` (max 65,535-byte payload).
- For payloads ≥ 0x10000 bytes the encoder (`0x102b90b0`) emits a special wrapper:
  `type = 0x00a0`, `len = 6`, followed by `inner_type u16 BE`, `inner_len u32 BE`,
  then the inner body. The decoder (`0x102a7ad3`) reads the 6-byte extension, reserves
  `inner_len`, then reads the inner body directly.
- Compressed-message transport wrappers `0x00a1` and `0x00e4` are decoded before
  dispatch (`0x102b9810`, `0x102b98f0`) using zlib `uncompress`; failure logs
  `Failed to decompress message of length %d (zipped %d)`. `zStream` also implements
  gzip framing (magic globals `0x1F 0x8B`, raw deflate windowBits `-15`, CRC32 and
  length validation) for resource/file transfer.

## 3. Payload obfuscation cipher and checksum

Every session message payload (`type != 1` handshake request) is encoded by a
stateful byte-add cipher with key `K` (32-bit), followed by one checksum byte.

### Encoder (`0x102b8860`), proven from disassembly

```c
// data[0..n-1] plaintext; appends 1 checksum byte in place
uint8_t bl = 0;
for (size_t i = 0; i < n; i++) {
    uint8_t dl = (uint8_t)(((key >> (bl & 31)) & 0xff) + bl);
    uint8_t b  = data[i];
    bl = (uint8_t)(bl + b);
    data[i] = (uint8_t)(b + dl);
}
data[n] = bl;           // wire length = n + 1
```

### Decoder (`0x102b8800`), proven from disassembly

```c
uint8_t last = data[n-1]; n--;
uint8_t bl = 0;
for (size_t i = 0; i < n; i++) {
    uint8_t dl = (uint8_t)(((key >> (bl & 31)) & 0xff) + bl);
    uint8_t b  = (uint8_t)(data[i] - dl);
    data[i] = b;
    bl = (uint8_t)(bl + b);
}
return bl == last;       // checksum match
```

- Failure produces `Failed to decode message %hu,%u` and closes the connection.
- The cipher is byte-wise and preserves equal plaintext bytes grouped by the same
  running sum; this explains the repeated-byte appearance of captured ciphertext.
- Session key choice uses `0x102a0750`, a non-zero 31-bit generator seeded from
  `_time64`/`_getpid`/`srand`/`rand` (used both for `K` and the initial sequence seed).

## 4. Handshake payloads

### 4.1 Client handshake request (22 bytes, plaintext)

Observed identical structure across all 60 captured sessions:

| Offset | Size | Type | Observed value / meaning |
|---:|---:|---|---|
| 0 | 4 | u32 LE | `516` (`0x0204`) — client BYOND major version |
| 4 | 4 | u32 LE | `276` (`0x0114`) — compatibility/protocol floor reported by client |
| 8 | 4 | u32 LE | `(K - 0x1140204) mod 2^32` — masked initial cipher key |
| 12 | 2 | u16 LE | initial sequence seed (low 16 bits of PRNG output; stored as expected sequence) |
| 14 | 4 | u32 LE | `1692` (`0x069c`) — build number |
| 18 | 4 | f32 LE | `-6.0` (`0xc0c00000` in all captures) — time/session-derived float (likely timezone/tick offset) |

Server recovers `K = field_at_8 + 0x1140204 (mod 2^32)` and stores it as the session
key. The client stores `K` before sending so it can decrypt the reply.

### 4.2 Server handshake reply (plaintext before encryption with `K`)

Observed structure across all 60 sessions:

| Field | Size | Description |
|---|---:|---|
| `version` | u32 LE | server BYOND version = `516` (`0x0204`) |
| `v2` | u32 LE | server compatibility/protocol floor = `490` (`0x01ea`) |
| `b1` | u8 | stored in server-info `+0x7a` (`1` observed) |
| `b2` | u8 | stored in server-info `+0x76` (`1` observed) |
| `b3` | u8 | protocol width/encoding flags, read only if version ≥ 0x1b1/433; stored at `0x1041bd30` (`1` observed = 4-byte `vint` width, non-legacy; bit1 set would enable `0x1043370d` legacy mode and be cleared) |
| `padding1` | 4 × n1 | random LE32 dwords; continue while `((v + 0x7fbf6400 + 0x01fdff2f) & 0x4008000) != 0` |
| `key_delta` | u32 LE | added to session key on both sides |
| `padding2` | 4 × n2 | random LE32 dwords; continue while `((v - 0x0820c01d + 0xfffbf700) & 0x402000) != 0` |

- `n1` observed 1..12, `n2` observed 1..15; the two padding runs account for the
  variable server handshake length (plaintext `11 + 4*n1 + 4 + 4*n2` bytes; observed
  plaintext lengths 23..83, all odd; encrypted wire lengths 24..84).
- After parsing, both sides update `K = (K + key_delta) mod 2^32` and switch to the new
  key for every subsequent message (`clink.cpp` `0x1003b6da` adds `key_delta`).

### 4.3 Negotiated feature thresholds

`clink.cpp` checks server version against thresholds while configuring client behavior:
`0x1db` (475), `0x1c7` (455), `0x1b1` (433), `0x1a5` (421), `0x15b` (347), `0x204` (516).
Version ≥ `0x15b` (347) enables the current protocol mode (state `2`); version ≥
`0x19d`/413 selects the multiplicative sequence generator below.

## 5. Sequence number algorithm (`0x102a69e0`)

For protocol version ≥ `0x19d` (413):

```c
next_seq = (uint16_t)(((uint32_t)seq * 0x43d4u) % 0xfff1u);
if (next_seq == 0) next_seq = 1;
```

For older versions: `next_seq = seq + 1` (16-bit). Verified against captures:
`0xf3f3 → 0x67f6 → 0x16fb → 0x1435 → 0xeb2a`.

- Client stores `expected_seq` at the handshake seed and advances after each sent frame.
- Server validates the `seq` prefix on every client frame; mismatch logs
  `Sequence number %4X expected but %4X received` and kills the connection.

## 6. Message serialization primitives

Internal `Msg` object (used by both directions) is a growable byte buffer with a small
allocation chunk header; the relevant layout observed in code:

```text
+0x00 u16 type
+0x02 u8  error/underflow flag
+0x04 u32 len (current payload length)
+0x08 u32 capacity
+0x0c u8* data pointer
```

The serializer library (`0x102b8800`–`0x102b9c00`) provides:

| Helper VA | Operation |
|---|---|
| `0x102b88f0` | read u8 |
| `0x102b8940` | read fixed byte block into caller buffer (clamped) |
| `0x102b8980` | read u16 LE |
| `0x102b8a90` | width-selected integer: u32 LE when flag byte `0x1041bd30` is nonzero, else u16 LE (zero-extended) |
| `0x102b89e0` | read 15-bit-chunk u30 (u16 LE; if bit15 set read second u16 and combine `(a & 0x7fff) | (b << 15)`) |
| `0x102b8b00` | read u32 LE |
| `0x102b8b60` | read u64 LE |
| `0x102b8bc0` | read NUL-terminated string into a `DMString` copy |
| `0x102b8e30` / `0x102b8ee0` | return pointer to in-place NUL-terminated string and advance cursor (`8ee0` has empty-string fallback on underflow) |
| `0x102b8c60` | string helper variant used by banner/pager handlers |
| `0x102b8f50` | reserve/bounds-check message buffer |
| `0x102b90b0` | `Msg::Encode`: frame message to wire header (BE16 type + BE16 len, or 0xa0 large wrapper) |
| `0x102b9160` | append u8 |
| `0x102b91d0` | append u16 LE |
| `0x102b92d0` | append u32 LE |
| `0x102b9320` | append float32 LE |
| `0x102b95c0` | append NUL-terminated string |
| `0x102b9620` | read in-place NUL string pointer (alt helper) |
| `0x102b97xx` | message reserve/clear/attach helpers |

The lower-level scalar functions live at `0x102518e0`–`0x10251c20` (u16 LE,
u32 BE, u32 LE, float32 LE, u64 LE, and writers). The **wire header** itself is
big-endian (`type u16 BE`, `len u16 BE`); observed game payloads otherwise use
**little-endian** multi-byte scalars.

The **wire header** itself is big-endian (`type u16 BE`, `len u16 BE`), while the
payload serializer is **little-endian**.

## 7. Observed message types (live minimal world)

All 60 auto-reconnect sessions captured produced identical plaintext message lengths and
constant field values (except session random key/delta and timing/counters). Full raw
decoded transcript is in `docs/evidence/decoded-session.md`.

### Server -> Client

| Type | Plain len | Observed payload | Inferred/proven meaning |
|---:|---:|---|---|
| `0x0001` | 23..83 | server handshake (above) | handshake/version/key-delta/padding |
| `0x003b` | 41 | config/capability block: flags, versioned int, u32 flags `0x2340`, optional versions 516/490, two u8, empty string, `"Commands"`, u8 `0xff`, build 1692, version 516 | server capabilities/versions/settings; exact schema in `13-protocol-codec-and-handler-semantics.md` §3.1 |
| `0x0072` | 86 | world name `SpecProbe`, `SR`, empty string, u32 0, u32 0, world/session id `0x0ae5f511`, flag byte, empty string, u8, `"default"`, u32 516, u32 2, u32 1, 32-hex ID `4a4155725e48516e805b36783dd2ef7b`, u32 516 | world/connection metadata passed to `0x100801a0`; exact schema doc 13 §3.2 |
| `0x00c8` | 6 | `20 00 20 00 00 00` | icon size u16×2 (`32,32`) + flags/native icons; calls `setIconSize`/`setNativeIcons`/`0x10083800` |
| `0x0011` | 14 | `01 00 68 65 6c 6c 6f 00 00 00 ff 00 04 00` | verb/command record (`hello` + two empty strings, flags, arg metadata); helper `0x10047f40` |
| `0x0026` | 64, 52 | `Guest-4055623708` then `client` records | Cid/atom/appearance record (`0x100467a0` 59-read versioned parser); marks dirty `0x40` |
| `0x0037` | 8 | `64 00 00 00 64 00 00 00` | timing ratio `a=100,b=100`; computes tick precision scaling/cap and `TimeLib::SetPrecision` |
| `0x003e` | 24 | 12 × u16: `0,0,1,1,2,2,0,0,1,1,1,1` | map dimensions/view/origin geometry; helper `0x10048710` (also used by 0x61/0x12/0x14 map tile updates) |
| `0x006a` | 8, 17 | flags 0x04...; flags 0x01/0x01 + typed Cid... | DSStat update: flags, panel list, Cid/panel selection, stat entries (name/Cid/u16), deletions, refresh; exact schema doc 13 §3.3 |
| `0x00ef` | 7 | `ff ff ff ff 00 00 00` | `SkinInfo_CIO(ulong 0xffffffff, str "", ushort 0)` = default skin info |
| `0x00cd` | 0 | empty | calls `0x1007c560` (flush/compact Cid display/stat lists) and marks `0x1040e00d=1` |
| `0x000e` | 0 | empty | resource/cache sync helper `0x10042f60`; empty payload triggers init/callback |
| `0x008d` | 0 | empty | appends 0 byte/reads in-place string and calls `0x10076a50(0,str,2)` (UI string callback) |
| `0x00af` | 4 | `00 00 00 00` | two NUL strings + optional u16 → DungClient vtable slot `0xd0` (`0x10077410`) |
| `0x0071` | 4 | `00 00 00 00` | versioned int scalar → `0x100167d0`: stores world/client state id and may transition loading state `0xf→3` |
| `0x0009` | 9 | `00 00 00 00 02 00 00 00 00` ×2 | reads two versioned ints; looks up/creates table object via `0x1005c1f0`, clears flags `~6`, marks dirty `4` |
| `0x0038` | 12 | 12 zero bytes | pointer/drag/cursor state: `vint cid` + optional 4 u16; `0x100749b0` invokes DungClient vtable slot `0x180` with over/drag/drop/all strings |
| `0x0021` | 21 | `03 02 00 80 00 80 00 00 00 00 00 01 00 00 00 00 00 02 00 00 00` | screen/map state composite: flags, client option bytes, mode/vint, typed Cid, two Cid lists; helper `0x1004b350` |
| `0x0007` | 12 | 12 zero bytes | map/stat state parse (`0x10048a00`): flags + optional bounds/offsets/client/Cid/stat fields; empty-ish probe sets zeros |
| `0x0018` | 0 | empty | reads repeated `vint` ids, appends cleanup/update list and resets Cid state (`0x1005ba00`/`0x10078a50`); marks dirty `4` |
| `0x0016` | 0 | empty | no-op handler `0x1003feb9` (observed once on shutdown/control path) |

### Client -> Server

| Type | Plain len | Observed payload | Handler / meaning |
|---:|---:|---|---|
| `0x0001` | 22 | client handshake (above) | handshake |
| `0x001a` | 47 | `00 00 7e cc ... 00 00 00 00 00 00` | phase-1 join/load message (`0x101d4820`); carries 40 random-looking bytes (session/auth/token material) plus fields |
| `0x00b7` | 0 | empty | phase-2 client trigger -> server handler `0x101db272` → `0x101df1e0` (server sends world/visibility/memory info) |
| `0x000b` | 4 | `00 00 00 00` | u32 query/command (`0x101dab42` → `0x101e6130`) |
| `0x000d` | 2 | `7f 00` | u16 setting/query (`127`) (`0x101dae48`) |
| `0x0019` | 0 | empty | client request/ack (`0x101dafa5`) |
| `0x0002..0x00f5` | — | — | phase-2 dispatch table in `docs/appendices/opcode-dispatch.md` |
| `0x0016` | 0 | empty | observed once |

Note: opcode `0x001a` is handled in server phase 1; after phase 2 it belongs to the
"Unexpected message" path. Conversely, most server→client opcodes reside in the client
`Cmsg.cpp` 90-entry table.

## 8. Error/limit diagnostics (strings from `byondcore.dll`)

```text
Sequence number %4X expected but %4X received
Big message %hu,%u received, shutting down
Failed to decode message %hu,%u
Failed to decompress message of length %d (zipped %d)
Network message underflow (%hu,%u)
Write callback called for socket with no data to send
Unexpected compression mixture (%d,%d)
Failed to set transport length on compressed data
Unexpected file transmission (packet_num = %u (expected = %u),max=%lu,pid=%d)
Missing download data: %u/%u (%u,%u)
```

## 9. Pager/Hub wire companion (separate channel)

`net/dtclink.cpp` implements the Pager/Hub data link used concurrently with the game
connection:
- message container shares `Msg`/cipher encode/decode (`0x102b8860`/`0x102b8800`)
  and logs `Pager msg type=%hu,length=%u`, `hub msg type=%hu, length=%u`;
- hub HTTP traffic uses `hub.byond.com`, `https://secure.byond.com/login.cgi/`,
  `http://www.byond.com/HubPorts`, `Sec-WebSocket-Key`/101 upgrade, gzip, and
  `ByondHttpServer` on the client side for local browser resources;
- pager command strings embedded in `dtclink.cpp`: `guild:`, `friend:`, `cofriend:`,
  `unfriend:`, `foe:`, `unfoe:`, `lookup:`, `online:`, `offline:`, `world:`, `status:`,
  `desc:`, `players:`, `host:`, `world_flags:`, `delfile:`, `hubfile:`, `title:`, `url:`,
  `clear:`, `clear worlds:`, etc.
