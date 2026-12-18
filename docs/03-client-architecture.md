# 03 — Client architecture (Dream Seeker)

## 1. Process and module roles

`dreamseeker.exe` is an MFC GUI shell over `byondcore.dll` and `byondwin.dll`.
It receives no exports of its own; its behavior lives in:
- `byondwin.dll` — windows, controls, graphics drivers, browser, skin renderer;
- `byondcore.dll` — `DungClient` (session and world state), `clink.cpp` (client link
  handshake/transport), `Cmsg.cpp` (server message dispatch), `Cthing.cpp` (atoms/CIDs
  and map-pop/appearance decoding), `Ctick.cpp` (client tick/timing),
  `Webrsc.cpp` (embedded HTTP/WebResource server for browser controls).
- `byondext.dll` — PNG/JPEG/GIF/Vorbis codecs; `fmodex.dll` — audio playback.

`byond.exe` is the launcher/hub-facing shell (accounts, pager UI, update/install,
Steam linking, cache cleanup) that spawns `dreamseeker.exe`, `dreamdaemon.exe`, or
`dreammaker.exe`. Strings confirm URLs `pager://updates`, `pager://update:byond`,
`byond://...`, `https://secure.byond.com/...`, and process-kill/update logic.

## 2. Client session object: `DungClient`

`DungClient` exports 160 methods. Grouped by concern they cover:

### Connection and lifecycle
`InitClient`, `ClearClient`, `CloseClient`, `TickClient`, `StartShutdown`,
`AutoReconnect_CIO` (vtable), `ConnectionClosed_CIO`, `FlushSockets_CIO`,
`CertFailed_CIO`, `StartupServer`, `ConnectToByondPager`, `EnablePager`,
`SetShutdownClient`, `GetShutdownClient`, `DelayLogin`, `DelayForPreloadRsc`.

### Login / pager / keys
`Login`, `RovingLogin`, `GuestLogin`, `Logout`, `IsGuest`, `SetGuest`,
`GetCurrentLoginKey`, `GetKeyList`, `KeyIsInstalled`, `KeyNamesEquivalent`,
`KeyPasswordEncryptionLevel`, `DeleteKey`, `GenKeyLoginCommand`,
`GenRovingKeyLoginCommand` (`PwordCryptLevel`), `IsByondMember`, `GetFriendInfo`,
`AddFriend`, `DelFriend`, `AddFoe`, `DelFoe`, `SendPages`, `PutsPager`,
`UninstallMyHub`, `AuthorizeLink`, `HandleLink`, `GetConnectionInfo`.

### World/state access
`GetServerVersion`, `GetServerIP`, `GetServerTickLag`, `GetClientTickLag`,
`GetTickLag`, `GetRemoteServerPort`, `GetPlayerCid`, `CidToRef`, `CidsEqual`,
`ValueToCid`, `GetCidName`, `GetCidLoc`, `GetCidIconList`, `GetCidSuffix`,
`GetCidPointer`, `GetCidMouseOpacity`, `GetCidRelativePos`, `GetMapIcons`,
`GetStats`, `LookupSound`, `ClientUsingMemory`, `GetKeepTime`.

### Commands/macros/input
`ParseCommand`, `ParseUserCommand`, `ExpandCommand`, `FullExpandCommand`,
`ExecMacro`, `GetMacroMode`, `SetMacroMode`, `GetChatMode`, `SetChatMode`,
`GetCommandPrefix`, `SetCommandPrefix`, `GetCommandHistory`,
`GetCommandArgValuesList`, `GetDefaultPromptText`, `SetLocalSkinPath`,
`SetHubType`, plus generated mouse/click/double-click/drag/drop/wheel command builders
(`GenMouse*Command`, `GenClickCommand`, `GenDblClickCommand`, `GenMouseDropCommand`) and
`ObjectCommand_CIO`, `ParseCommand_CIO`, `ExpandCommand` helpers.

### UI callbacks implemented by `byondwin` (virtual, `_CIO` suffix)
`Render_CIO(MapIconList*, PixBits&)`, `MeasureMaptext_CIO`,
`PasswordBox_CIO`, `BeginDelay_CIO`, `DelayOutput_CIO`, `PutsSplash_CIO`,
`CloseSplash_CIO`, `ProfileResults_CIO`, `ResourcesReceived_CIO`,
`SkinInfo_CIO`, `SkinLoaded_CIO`, `SoundQuery_CIO`, `WorldUrl_CIO`,
`IgnorePreloadRscUrl`, `DebugIO_Event`.

### Profiling / cache / resources
`EnableClientProfile`, `ResetClientProfile`, `RequestClientProfile`,
`RequestServerProfile`, `AddToClientProfile`, `ResetIcons`, `RegisterIconFrameBounds`,
`ResetCache`, `ImportResources`, `RefreshCursors`, `RefreshScreens`,
`GetServerVersion`, `IsDebuggingNetwork`, `DebugNetwork`.

## 3. Login/connection flow (proven static + observed wire)

1. `clink.cpp` creates a 0x560-byte client socket/connection object and starts the
   session (`connect` helper at `0x102a6da0`, `ClientSocket` base constructor
   `0x102a5050`).
2. `clink.cpp` handshake generator at `0x10039270`:
   - builds message type 1 with `u32 516 (0x204)`, `u32 276 (0x114)`,
     random 32-bit session key `K` masked as `K - 0x1140204`,
     optional `u16` initial sequence seed, `u32 1692 (0x69c)`,
     `f32` time/session-derived value (`-6.0` in all observed captures);
   - sends the unencrypted handshake frame;
   - stores `K` in the connection's cipher-key field for decrypting the server reply.
3. Server reply type 1 is decrypted with `K`, its key delta is added, and the client
   switches to session mode (sets state byte to `2`, records negotiated version in
   `0x1041bd70`, enables compressed/command features by version thresholds 347, 413,
   421, 433, 455, 475, 490, 516).
4. Client message queue begins with:
   - `0x1a` (47 bytes) phase-1 join/load message;
   - `0xb7` empty, `0x0b` (u32), `0x0d` (u16), `0x19` empty in the minimal world
     (see `docs/evidence/decoded-session.md`).
5. Server immediately streams world configuration/appearance/stat/ICON/verb messages
   (observed server→client types `0x3b, 0xef, 0x0e, 0x6a, 0xcd, 0x37, 0xc8, 0x3e, 0x8d,
   0xaf, 0x72, 0x71, 0x11, 0x26, 0x09, 0x38, 0x21, 0x07, 0x18, 0x6a`).

## 4. Client message dispatch (`Cmsg.cpp`)

A single dispatch entry (`0x1003e730`) handles wire message types up to `0x101`:

- Specialized fast-path in `clink.cpp` (`0x1003ac70`): types `1` (handshake),
  `28`/`31`/`40` (link/prompt paths), `55` (data transfer), `157/158` (bulk/file),
  and default parser callback.
- General switch at `0x1003e730`: 90-entry function table (`0x1004113c`) indexed by a
  258-byte opcode map (`0x100412a4`); default handler `0x100410cd`.
- Handlers read fields through the shared message reader library (corrected in
  `docs/13-protocol-codec-and-handler-semantics.md` §1): `0x102b88f0` u8,
  `0x102b8940` fixed bytes, `0x102b8980` u16 LE, `0x102b89e0` 15-bit-chunked
  u30, `0x102b8a90` version-width integer (u16 if `0x1041bd30==0` else u32 LE),
  `0x102b8b00` u32 LE, `0x102b8b60` u64 LE, `0x102b8bc0` NUL string into
  `DMString`, `0x102b8e30`/`0x102b8ee0` in-place NUL string pointers, plus
  writers `0x102b9160`/`0x102b91d0`/`0x102b92d0`/`0x102b9320`/`0x102b95c0`.
- Full opcode→handler mapping is in `docs/appendices/opcode-dispatch.md`;
  read-signature/callee annotations are in
  `docs/appendices/opcode-semantics.md`.

### Client-side message domains (proven by handler call graph)
- **`Cmsg.cpp` message switch**: routing, stat-panel updates (`DSStat`), map/atom
  changes (`MapIconList`, `Cid`), resources, text, sound, interface/skin updates.
- **`Cthing.cpp`**: atom/world object layer (`Cid`, `MapIcon*`, `MapPop` style objects),
  appearance fields (icon, icon_state, dir, layer, plane, color, alpha, pixel offsets,
  step/offset bounds, filters, particles, transform, text/maptext).
- **`Ctick.cpp`**: client frame/tick timing/lag handling; interacts with `DungClient`
  tick-lag getters (`GetClientTickLag`, `GetServerTickLag`, `GetTickLag`).
- **`Webrsc.cpp`**: embedded HTTP resource server handler (serves local skin/HTML/assets
  to in-game browser controls); uses `ByondHttpServer`/`ByondHttpRequest`.

## 5. UI and skin architecture (`byondwin.dll` + `byondcore` I* model)

### Abstract interface model in `byondcore`
`IFace` owns `IWindow` objects containing typed child elements:
`IMainElem`, `IChildElem`, `IPaneElem`/`IWindowElem`, `IOutputElem`, `IInputElem`,
`IGridElem`, `IMapElem`, `ILabelElem`, `IButtonElem`, `IBarElem`, `IInfoElem`,
`IBrowserElem`, `ITabElem`, `IMenuElem`, `IMacroElem`, `IElem`.
Each element supports property access (`IParam`, `IValue`, typed `IString`, `IPosition`,
`IPositionFloat`, `ISize`, `IEnum`, `IBool`, `IColor`) and XML serialization
(`FormatXML`/`FormatXMLBody`/`Read`/`Write`) for skin `.dmf` files.

### Concrete controls in `byondwin.dll`
- `CIMainCtrl`, `CIMainCommonCtrl`, `CIChildCtrl`, `CIPaneCtrl`, `CIWindowCtrl`,
  `CIOutputCtrl`, `CIInputCtrl`, `CIGridCtrl`/`CVDMGridCtrl`, `CIMapCtrl`,
  `CIMenuCtrl`, `CIMacroCtrl`, `CIBrowserCtrl`, `CITabCtrl`, `CILabelCtrl`,
  `CIButtonCtrl`, `CIBarCtrl`, `CIInfoCtrl`, `CIInfoGrid`, `CIList` helpers.
- Dialogs/wizard pages: `CVColorDlg`, `CVProfileDlg`, `CVNetworkProfilePage`,
  `CVClientProfilePage`, `CVFileDlg`, `CVMessageBox`, `CVTextDlg`, `CVNumDlg`,
  `CJoystickSetupDlg`, `CDIJoystick`, `Gamepad*`, `MMTimer`.
- Framework: `CGridCtrl` (330 methods), `CSyntaxEditCtrl`/`CSyntaxEditBuffer` (used by
  Dream Maker and script editing), `BCMenu`, `CNewLabel`, `CVHTMLCtrl`/`CVHTMLCtrl2`,
  `CHubSplash`, `HubSplashInterface`, `CHubSplashHttpLink`, `CSystemTray`,
  `CTaskbarNotifier`, `CDialogSK`, `CResizable*`, `DungThemeManager`, `DungRichText`.
- Skin files: `cfg/byond.dmf` (default skin), `defaultSkin.dms`/`skin.dmf`/`skin_version`
  strings; local skin copies cached per world (`Loading local copy of skin for %s`).

## 6. Rendering and graphics

- **Drivers**: `GraphicsDriver::HardwareDriverFactory(GraphicsWnd*)` and
  `GraphicsDriver::SoftwareDriverFactory(GraphicsWnd*, CDC*, ...)`.
- **Hardware**: Direct3D 9 via `d3dx9_43.dll` (`D3DXCreateEffect`,
  `D3DXCreateSprite`, `D3DXCreateTexture`, `D3DXCreateFontW`, `D3DXMatrix*`), with
  `SoftwareGraphicsDriver` GDI fallback (`Unable to render graphics in DirectX.
  Falling back on software (GDI) mode.`).
- **Surfaces**: `GraphicsSurface`, `GraphicsWnd`, `GraphicsText`, `GraphicsTextMetrics`,
  `IconList`/`IconInfo`.
- **World rendering model**: `MapIconList` holds visible `MapIcon`/`MapIconBase`/
  `MapIconContext` entries with bounds, `PixBits`/`PixBitsShared` pixel blocks,
  `ColorMatrix`, `FilterBase`/`FilterChain`/`SharedFilter`, `Particle`/`ParticleSetData`,
  `MapTextLink`/`MapTextLinkHover`, `MouseParams` (hit testing/logical screen).
- **Icon format handling**: `DMIcon` manages frames/graphics, `readIcon`/`writeIcon`/
  `writePixels`/`readIconPixels`, transforms (`turnIcon`, `flipIcon`, `scaleIcon`,
  `shiftIcon`, `cropIcon`, `insertIcon`, color ops); DMI versions v3/v4 are mentioned.

## 7. Audio, browser, Steam and misc client subsystems

- **Audio**: FMODex (`fmodex.dll`) loaded dynamically; `Sound`, `SoundChannelInfo`,
  `LookupSound`, `SoundQuery_CIO`, Vorbis decoders in `byondext.dll`.
- **Browser**: MFC `CHTMLCtrl`/`CVHTMLCtrl2` and WebView2 (`CreateCoreWebView2EnvironmentWithOptions`);
  `Webrsc.cpp` serves local resources over `ByondHttpServer` on loopback
  (`http://127.0.0.1:<port>` strings), browser options profiles.
- **Steam**: dynamically resolved `steam_api.dll` (`SteamAPI_Init`, `SteamAPI_GetHSteamUser`,
  `SteamUser021`/`SteamUtils010`), link/login dialogs in `dreamseeker.exe`.
- **Input**: keyboard/macro/alias system (`IMacro*`, `.dms` script language with
  `command_text`, aliases, `#define`, `macro ...`), joystick/gamepad mapping
  (`CDIJoystick`, `Gamepad`, `GamepadMap`, `DGHID`/DI input).
- **Crash/telemetry**: `DebugIO_Event`, trace-log files (`trace.txt`), crash handler in
  `dd.exe`/`dreamdaemon` using `dbghelp` stack walking.
