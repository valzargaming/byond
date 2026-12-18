# 02 — Module architecture

This document maps the four principal code containers and their exported C++ surface.
Full demangled symbol lists with RVAs are in `docs/appendices/*.exports.tsv`.

## 1. `byondcore.dll` — engine core

2,836 exports, 408 imports, ImageBase `0x10000000`. It contains the shared runtime used
by every BYOND executable. Export class counts include:

| Class / subsystem | Exported methods | Responsibility |
|---|---:|---|
| `DungClient` | 160 | Client session state, resource/skin/login, map/icon access, command parsing, audio lookup, network send |
| `DungServer` | 71 | Server host state, ports, security level, bans/friends, reboot, hub/pager, profiling |
| `DungPager` | 66 | Hub/Pager connection, login/key management, hub search/detail, downloads, friends/foes, installation |
| `DungClientServer` | 14 | Shared client/server interface with two vtable subobjects (hosted world / in-client server) |
| `DungBuilder` | 101 | Compiler + world/map/resource builder; exposes load/save/update/probe/resource methods |
| `SocketLib` | 39 | Winsock wrapper: nonblocking sockets, callbacks, timers/WM events, DNS lookup, loopback sockets |
| `LocalDB` | 55 | Embedded SQLite hub cache (`localhub.db`): hub/live/server/user/medal tables and queries |
| `TimeLib` | 53 | Timer queue, tick/backlog accounting, high-resolution time |
| `StringEditor`/`DMString*` | 160+ | Mutable string builder, JSON/HTML/URL/XML/Base64/DM escaping, byte buffers |
| `DMIcon` / `MapIconList` / `Filter*` | 100+ | Icon frame graph, transforms, filters, map icon contexts, particles |
| `ByondHttpServer` / `ByondHttpRequest` / `ByondHttpServerLink` | 11 / 17 / 14 | Embedded HTTP/1.1 server and connection parser, used by WebRSC/CGI/hub |
| `DungThreadManager` / `DungThreadPool` / `DungThread*` | 40+ | Cooperative callback/thread/event primitives |
| `DMTextPrinter` | 54 | Rich text layout/printer abstraction used by client/server HTML text |
| `DSStat` | 41 | Client-side stat panel model (verbs, panels, CIDs, values) |

### Major non-exported internal subsystems (proven by globals/strings/regions)

- **Message codec core** near `0x102b7e00`–`0x102b9d00`:
  - message struct with fields: `+0x00 u16 type`, `+0x02 error flag`, `+0x04 len`,
    `+0x08 cap`, `+0x0c data pointer`, `+0x18 inline buffer`, `+0x41c/+0x420/+0x424`
    auxiliary block state;
  - typed readers/writers: u8, LE16/32/64, BE16/32, 15-bit-chunk varint, length strings,
    and `Msg::Encode` (`0x102b90b0`) which emits the wire header and optional 0xa0 wrapper;
  - payload cipher encode (`0x102b8860`) and decode (`0x102b8800`).
- **`zStream`** near `0x102a2xxx`: gzip framing over raw deflate (`deflateInit2_` /
  `inflateInit2_` with windowBits `-15`, CRC32, length checks, 0x400/0xC00 buffers);
  used for cache/wire compressed blocks and resource streams.
- **UI abstract model** (`IFace`, `IWindow`, `IMainElem`, `IMapElem`, `IOutputElem`,
  `IGridElem`, `IButtonElem`, `ILabelElem`, `IInputElem`, `IBrowserElem`, `IMenu*`,
  `IMacro*`, etc.): value/type system plus XML reader/writer used for `.dmf` skins.
  It lives in `byondcore` so both client (`byondwin` renderer) and Dream Maker share it.
- **Image pipeline** (`DMIcon`, `PixBits*`, `MapIconList`, `Filter*`, `ColorMatrix*`,
  `DMTextPrinter`): frames, compositing, scaling/turning/tinting, blending, particles.
- **Embedded SQLite** (full SQL statements and `sqlite_*` strings in `byondcore`).

### Key `byondcore` string-identified features

- Network: `ClientSendMsg(%hu,%u) (%d)`, `msg type=%hu, length=%u`,
  `server msg type=%hu,length=%u`, `Pager msg type=%hu,length=%u`,
  `hub msg type=%hu, length=%u`, `Sequence number %4X expected but %4X received`,
  `Big message %hu,%u received, shutting down`, `Failed to decode message %hu,%u`,
  `Failed to decompress message of length %d (zipped %d)`.
- Security: safe/trusted/ultrasafe strings and `Safety violation: tried to use shell()` /
  `external call_ext() or load_ext()`.
- Savefiles: version error strings, auto-recovery/export strings, corruption recovery.
- Hub: HTTP SQL schema, `hub.byond.com`, `https://secure.byond.com/login.cgi/`,
  `BYOND Hub: Access denied!`, pager command keywords.

## 2. `byondext.dll` — codecs/extensions library

567 exports, all plain C names. The module is a statically linked bundle of third-party
libraries; its only BYOND-authored import surface is the exported C API of those libs.

| Group | Representative exports |
|---|---|
| zlib | `deflate*`, `inflate*`, `compress*`, `uncompress`, `crc32*`, `adler32`, `gz*` |
| minizip | `zipOpen*`, `zipWriteInFileInZip`, `zipClose*`, `unzOpen*`, `unzReadCurrentFile` |
| libpng | `png_create_read_struct`, `png_read_image`, `png_set_IHDR`, `png_write_image`, … |
| libjpeg | `jpeg_CreateCompress`, `jpeg_start_decompress`, `jpeg_read_scanlines`, … |
| giflib | `DGif*`, `EGif*`, `MakeSavedImage` |
| Ogg/Vorbis | `vorbis_*`, `vorbis_encode_*`, `vorbis_analysis_*`, `vorbis_synthesis_*` |

`byondcore` imports only the subset needed for the runtime (png/jpeg/deflate/zip/unzip/
crc32/uncompress/GIF); `dreammaker` imports deflate/inflate for map/resource compression.
FMODex (`fmodex.dll`) is loaded separately by the client/editor for audio.

## 3. `byondwin.dll` — Windows presentation and tool layer

4,254 exports, dominated by MFC-derived classes and BYOND's custom controls:

- **`CI*` control hierarchy**: `CIMainCtrl`, `CIMainCommonCtrl`, `CIChildCtrl`,
  `CIPaneCtrl`, `CIOutputCtrl`, `CIInputCtrl`, `CIGridCtrl` / `CVDMGridCtrl` /
  `CVDMTCtrl`, `CIMapCtrl`, `CIMenuCtrl`, `CIMacroCtrl`, `CIBrowserCtrl`, `CITabCtrl`,
  `CILabelCtrl`, `CIButtonCtrl`, `CIBarCtrl`, `CILabelCtrl`, `CIInfoCtrl`,
  `CIWindowCtrl`, etc. These implement `IWindow*`/`IFace` elements from `byondcore`.
- **Editor/widget framework**: `CGridCtrl` (330 methods), `CGridCell*`, `CSyntaxEditCtrl`
  (172), `CSyntaxEditBuffer`, `SyntaxEditCookie`, `BCMenu`, `CNewLabel`,
  `CVHTMLCtrl`/`CVHTMLCtrl2` (IE/WebView-hosted HTML), `CVTreeCtrl*`, `CDialogSK`,
  `CResizable*`, `CVColorDlg`, `CVProfile*Page`, `CVNetworkProfilePage`,
  `CVClientProfilePage`, `CVProfileDlg`, `CJoystickSetupDlg`, `CDIJoystick`, `MMTimer`.
- **Graphics**: `GraphicsDriver`, `SoftwareGraphicsDriver`, `GraphicsWnd`,
  `GraphicsSurface`, `GraphicsText`, `GraphicsTextMetrics`, `IconList`, `IconInfo`,
  `DungRichText`, `DungThemeManager`. Imports `d3dx9_43.dll` (`D3DXCreateEffect`,
  `D3DXCreateFontW`, `D3DXCreateSprite`, `D3DXCreateTexture`, matrices) and GDI/MSIMG32
  (`AlphaBlend`, `TransparentBlt`, `GradientFill`).
- **Browser/hub**: `CIBrowserCtrl`/`CVHTMLCtrl2`, `ByondHttpServer` integration,
  `WebView2Loader.dll` (`CreateCoreWebView2EnvironmentWithOptions`), `CHubSplash`,
  `HubSplashInterface`, `CHubSplashHttpLink`.
- **App infrastructure**: `CWinAppEx`, `CSystemTray`, `CTaskbarNotifier`, `CFileDialogEx`,
  `CHyperLink`, `CCreditsBox`, `CAboutDlg`, `CSystemTray`.

`byondwin` uses MFC 14.0 Unicode (`mfc140u.dll`); `dreamdeploy.exe` uses ANSI MFC
(`mfc140.dll`).

## 4. Executables

### `dreamseeker.exe` — game client
Depends on `byondwin.dll`, `byondcore.dll`, MFC, GDI/USER, COM, Version/PSAPI.
Contains the MFC application shell and the `DungClient`-derived client UI; exports none.
All protocol/session logic is in `byondcore` (`DungClient`, `clink.cpp`, `Cmsg.cpp`).
Launch accepts `byond://host:port` style URLs, `-trusted`, `-safe`, `+connect`.

### `dreamdaemon.exe` and `dd.exe` — world server
- `dreamdaemon.exe` is the MFC GUI host (world selector, port, visibility, security,
  log, status, "Send Topic To World", copy URL).
- `dd.exe` is the **terminal DreamDaemon** front-end (console commands, crash trace,
  `-version`, `-console`, `-safe`, `-trusted`, `-ultrasafe`, `-invisible`, `-cgi`,
  `-map-threads N`, `-ports`, `-profile`, `-once`, `-log`, `-logself`, `-trace`).
- Both link `byondcore` and use `DungServer`.

### `dm.exe` / `dreammaker.exe` — toolchain
- `dm.exe` is the console compiler driver, linking only `byondcore` + CRT.
- `dreammaker.exe` is the MFC IDE (source editor, object tree, map/icon editor)
  linking `byondwin`, `byondcore`, `byondext`.
- Both drive `DungBuilder` (compile DB, map-pop buffers, resource import, DMP/DMB save).

### `byond.exe` — launcher/pager shell
Uses `byondwin` + `byondcore`; contains hub/pager HTML and update/install messages,
`pager://` links, Steam login UI, cache cleanup, and runs child tools (`dreamseeker.exe`,
`dreamdaemon.exe`, `dreammaker.exe`).

### `dreamdeploy.exe` — updater
MFC ANSI helper that terminates running BYOND processes, copies staged binaries into
place, and reports update failures. No BYOND core imports (only MFC/CRT/Windows).

## 5. Embedded third-party components

| Component | Location | Evidence |
|---|---|---|
| SQLite 3 | `byondcore.dll` statically linked | `sqlite_version`, `CREATE TABLE ...`, FTS4 messages |
| zlib/minizip | `byondext.dll` | exports + `dreammaker` imports |
| libpng/libjpeg/giflib | `byondext.dll` | exports |
| libogg/libvorbis | `byondext.dll` | exports `vorbis_*` |
| FMODex | `fmodex.dll` | exports, client audio calls in strings |
| DirectX 9/D3DX | `byondwin.dll` imports + `directx/` redist | `d3dx9_43.dll` imports |
| WebView2 | `byondwin.dll` + `WebView2Loader.dll` | imports / embedded browser controls |
| Steamworks | dynamically resolved (`steam_api.dll`, `SteamAPI_*`) | strings in client/core |
| libdivide | `byondcore.dll` | templated `libdivide::divider` exports |
| WIL | resource headers only in `byond.exe`/`dreammaker` | path strings `wil/resource.h` |
