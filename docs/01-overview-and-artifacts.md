# 01 — Distribution overview and artifacts

## 1. Source artifact

`516.1692_byond.exe` is a 7,285,187-byte **Nullsoft (NSIS-3) self-extracting installer**
with an LZMA-compressed payload containing 59 files (21,386,193 bytes extracted).
7-Zip reports the installer header size as 43,199 bytes and embedded stub as 63,488 bytes.

The version string inside every core binary is:

```text
5.0.516.1692 (5.0 Public)
```

Toolchain identifiers (`byondwin.dll`/`dreamseeker.exe`/`dreammaker.exe`/`byond.exe`):

```text
C:\Program Files (x86)\Microsoft Visual Studio\2019\Community\VC\Tools\MSVC\14.29.30133\...
```

All BYOND modules are **PE32 i386** images built with MSVC 14.29, with PDB paths under
`C:\BYOND\Code\dung\release\*.pdb` and source paths under
`C:\BYOND\Code\dung\libdung\...`.

## 2. Installed file inventory (proven)

| Path | Size | Role |
|---|---:|---|
| `bin/byond.exe` | 1,608,192 | Launcher / hub front-end / updater-facing GUI executable |
| `bin/byondcore.dll` | 4,486,144 | Core engine: DM runtime/pager/client/server/network/HTTP/SQLite/UI model |
| `bin/byondwin.dll` | 2,720,768 | MFC/Windows GUI layer, controls, graphics drivers, skin/HTML/editor widgets |
| `bin/byondext.dll` | 1,976,320 | Media/codec library: zlib/minizip, libpng, libjpeg, giflib, Ogg/Vorbis |
| `bin/dd.exe` | 38,400 | Console DreamDaemon front-end (`Dream Daemon terminal`) |
| `bin/dm.exe` | 46,080 | Console DM compiler front-end |
| `bin/dreamdaemon.exe` | 268,800 | GUI DreamDaemon (server host) |
| `bin/dreamseeker.exe` | 899,584 | GUI BYOND game client |
| `bin/dreammaker.exe` | 2,145,280 | Dream Maker IDE + map/icon editor |
| `bin/dreamdeploy.exe` | 51,200 | In-place updater/installer helper |
| `bin/fmodex.dll` | 381,440 | FMODex audio runtime (UPX-compressed) |
| `bin/WebView2Loader.dll` | 117,328 | Microsoft Edge WebView2 loader |
| `bin/trace.bat` | 16 | Tracing helper |
| `byondapi/*` | — | Public BYONDAPI header, C++ wrappers, import `.lib`, and sample |
| `cfg/*` | — | Default skin (`byond.dmf`), TELNET/IRC script modules, stub `.dm`, joystick map |
| `directx/*` | — | DirectX 9 redistributable / D3DX shims for older Windows |
| `help/*` | — | Compiled CHM help and HTML reference |
| `$1/npbyond.dll` | 40,960 | Netscape-style plugin stub kept in installer payload |

Full SHA-256 hashes of every binary are in `docs/evidence/sha256sums.txt`.

## 3. PE metadata (proven)

| Binary | ImageBase | Entry RVA | Sections | Notes |
|---|---:|---:|---|---|
| `byondcore.dll` | `0x10000000` | `0x389805` | `.text .rdata .data .rsrc .reloc` | 2,836 exports; 408 imports |
| `byondext.dll` | `0x10000000` | `0x5e7a3` | `.text .rdata .data .rsrc .reloc` | 567 exports; 82 imports |
| `byondwin.dll` | `0x10000000` | `0x1386df` | `.text .rdata .data .rsrc .reloc` | 4,254 exports; MFC 14.0 Unicode |
| `dreamseeker.exe` | `0x400000` | `0x73338` | 5 sections | GUI, imports `byondcore`, `byondwin`, MFC |
| `dreamdaemon.exe` | `0x400000` | `0x1eeb1` | 5 sections | GUI, imports `byondcore`, `byondwin`, MFC |
| `dreammaker.exe` | `0x400000` | `0x2d9c` | 8 sections (incl. `.idata`, `.tls`, `.00cfg`) | MFC, `byondwin`, `byondcore`, `byondext` |
| `byond.exe` | `0x400000` | `0x599e1` | 5 sections | MFC, `byondwin`, `byondcore`, WebView-related resources |
| `dd.exe` | `0x400000` | `0x49d0` | 5 sections | console wrapper for server |
| `dm.exe` | `0x400000` | `0x6197` | 5 sections | console wrapper for compiler |
| `dreamdeploy.exe` | `0x400000` | `0x371d` | 5 sections | updater, imports `mfc140.dll` |

All images have `DLL_CHARACTERISTICS_DYNAMIC_BASE` and `NX_COMPAT`.
`byondcore.dll`/`byondwin.dll`/`byondext.dll` are relocatable Windows DLLs with rich
C++ export tables (the complete undecorated inventories are in `docs/appendices/`).

## 4. Dependency graph (proven from imports)

```text
                  dreammaker.exe       dreamseeker.exe       dreamdaemon.exe      byond.exe       dd.exe / dm.exe
                    |      |              |       |              |       |            |               |
                    v      v              v       v              v       v            v               v
              byondwin.dll <--------- byondwin.dll ----------> byondwin.dll     byondwin.dll     (console)
                    |                 |               |            |                |
                    +-----------------+-------> byondcore.dll <---+----------------+
                                                     |  ^
                                                     v  |
                                              byondext.dll
                                        (zlib, minizip, libpng, libjpeg, giflib,
                                         ogg/vorbis, png/jpeg helpers)

byondwin.dll: MFC 14.0U, D3DX9_43 (D3DXCreateEffect/Font/Sprite/Texture),
              WebView2Loader, GDI/USER/COMCTL/SHELL/ole32/OLEAUT, UxTheme, dwmapi
byondcore.dll: byondext, WSOCK32/WS2_32, WINHTTP, WINMM (timers), ADVAPI32 registry,
               SHELL32, MSVCP140, VCRUNTIME140, UCRT api-ms-win-crt-*
dreamseeker.exe: byondcore, byondwin, VERSION, PSAPI, WS2_32, MFC, UCRT
dreamdaemon.exe: byondcore, byondwin, MFC, WS2_32, UCRT
dreammaker.exe: byondwin, byondcore, byondext (deflate/inflate), MFC, UCRT
dm.exe: byondcore only (+ CRT)
dd.exe: byondcore, dbghelp (crash stack symbolization), USER32/KERNEL32/CRT
```

`byondcore.dll` reaches `byondext.dll` for image/audio/zip/zlib primitives:
`deflateInit2_`, `deflate`, `inflateInit2_`, `inflate`, `uncompress`, `crc32`,
`zipOpen*`, `unzOpen*`, libpng/libjpeg, GIF (`DGif*`/`EGif*`), and Vorbis.

## 5. Runtime file conventions observed or present in strings

- Installation root layout: `bin/`, `cfg/`, `help/`, `directx/`, plus `byondapi/`.
- World files: `.dmb` (compiled world), `.rsc` (resources), `.dme`/`.dm` (source),
  `.dmm` (map), `.dmp` (map-pop/object data), `.dmf` (skin/interface), `.dms` (script).
- Runtime artifacts in the user data folder: `localhub.db` (SQLite hub cache),
  `http_cache.rsc`, `.dyn.rsc`, `.flash.rsc`, `byond.rsc`, `buggy.rsc`, `key.txt`,
  `trusted.txt`, `bgicert.db`, `cgicert.str` (names from binaries).
- Registry key: `Software\Dantom\BYOND`.

## 6. Source-tree leakage (proven)

The release binaries contain `__FILE__` strings from the original `libdung` tree:

```text
libdung/builder/dmlex.cpp          libdung/client/Cmsg.cpp        libdung/net/clisock.cpp
libdung/builder/dmpp.cpp           libdung/client/Cthing.cpp      libdung/net/dtclink.cpp
libdung/client/clink.cpp           libdung/client/Ctick.cpp       libdung/net/srvsock.cpp
libdung/client/dungclient.cpp      libdung/client/Webrsc.cpp      libdung/net/Wsocklib.cpp
libdung/server/Sfile.cpp           libdung/server/slink.cpp       libdung/server/Slinkdef.cpp
libdung/server/Stick.cpp           libdung/utils/Cache.cpp        libdung/utils/Config.cpp
libdung/utils/Dbtable.cpp          libdung/utils/htmlparser.cpp   libdung/utils/Strtab.cpp
libdung/utils/Timelib.cpp          libdung/utils/Txtprn.cpp       libdung/utils/Wtimelib.cpp
```

Address ranges in `byondcore.dll` correlate as follows (inferred from log/assert
references and matching function roles):

| Source file | Approximate VA range (ImageBase 0x10000000) | Key contents |
|---|---|---|
| `client/clink.cpp` | `0x10039000`–`0x1003b5xx` | client connection setup, handshake send/receive, telnet/IRC helper, send wrapper |
| `client/Cmsg.cpp` | `0x1003e730`–`0x1004e200` | client message dispatch and parsers (90-entry jump table) |
| `client/Cthing.cpp` | `0x10062xxx`–`0x10073xxx` | Cid/atom/map-pop decoding and appearance/map helpers |
| `client/Ctick.cpp` | `0x1007dxxx`–`0x1007exxx` | client tick/timing logic |
| `client/Webrsc.cpp` | `0x1008dxxx`–`0x1008exxx` | web resource HTTP server handler |
| `client/dungclient.cpp` | `0x10087ab0`–`0x1008a4c0` | exported `DungClient` front-end methods |
| `net/clisock.cpp` | `0x102a5xxx`–`0x102a9xxx` | `ClientSocket` framing/cipher/codec, compression, upload/download queues |
| `net/dtclink.cpp` | `0x102acxxx`–`0x102b0xxx` | hub/pager data-link messages, hub info parsing, pager commands |
| `net/srvsock.cpp` | `0x102b8xxx`–`0x102baxxx` | server-side socket/accept/read helpers and zlib message decompression |
| `net/Wsocklib.cpp` | `0x102ba0a0`–`0x102bbbxx` | `SocketLib` Winsock wrapper/callback pump |
| `server/Sfile.cpp` | `0x1018dxxx`–`0x1019bxxx` | server file/save/resource operations |
| `server/slink.cpp` | `0x101b7000`–`0x101c9000` | server client link, handshake, HTTP/telnet/WebSocket detection |
| `server/Slinkdef.cpp` | `0x101ccfxx`–`0x101cd1xx` | server link definitions / helpers |
| `server/Stick.cpp` | `0x1022axxx` | server tick loop helpers |
| `utils/*` | `0x1023dxxx`–`0x1029exxx` | cache, config, DB table, HTML parser, string table, time, text printing |

## 7. Unknowns / not extracted in this pass

- No PDB files were present in the installer; all recovery is from PE exports, RTTI
  strings, disassembly, embedded `__FILE__`, and live protocol observation.
- Not every internal (non-exported) function has a semantic name; exported class/method
  names and source-file regions are the reliable index.
- Some numeric enum semantics (e.g. individual UI enum codes, hub command handlers) are
  inferred from payload fields rather than exhaustively traced.
