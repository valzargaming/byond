# Appendix: annotated message handlers and field-read signatures

Derived by disassembling `byondcore.dll` handler bodies and message reader/writer helpers. `reads` lists the reader primitives invoked directly in the handler in order (u8, u16, u30, vint, u32, u64, str, strDM); `vint` is the version-negotiated width int (u16 if byte `0x1041bd30` is 0, else u32). Writer calls to the reply buffer are omitted. Callees are internal addresses unless an exported symbol is shown. Observation flags come from the live minimal-world capture (`evidence/decoded-session.md`).

## Server -> client (`Cmsg.cpp`, entry `0x1003e730`, jump table `0x1004113c`)

| Opcode | Handler | Observed | Direct reads (in order) | Notable callees / strings |
|---:|---:|:---:|---|---|
| 0x77 | `0x1003e7d5` |  | str, u32 | `0x10083730` |
| 0x76 | `0x1003e848` |  | u8, u16, u32, u16 | `0x10006e00` ~DSStatLine(void) |
| 0x8d | `0x1003ea18` | yes | rd_str | `0x10076a50` |
| 0xc8 | `0x1003ea4b` | yes | u16, u16, u16 | `0x1009f030` void __cdecl setIconSize(unsigned short, unsigned ; `0x1009f060` void __cdecl setNativeIcons(unsigned char) |
| 0xef | `0x1003eb85` | yes | u32, str, u16 | — |
| 0xaf | `0x1003ec07` | yes | — | `0x100438c0` |
| 0xe2 | `0x1003ec15` |  | u16 | — |
| 0xc2 | `0x1003ec81` |  | str, u32 | `0x10280e00` StringEditor(void); `0x102839f0` AddPrintf(char const *, ...); `0x10288c50` TerminateStr(void); `0x102812a0` ~StringEditor(void); str:BYOND Members don't have to wait to play this game. Become a | <refer:%08x> | <delay> |
| 0x79 | `0x1003edb7` |  | — | `0x10291750`; `0x10292020`; `0x10299d50`; `0x100800d0`; str:BYOND.world. |
| 0x71 | `0x1003ee55` | yes | vint | `0x100167d0`; `0x100613e0` |
| 0x72 | `0x1003eeac` | yes | — | `0x10045710` |
| 0x62 | `0x1003eeba` |  | str, str, str, u32, u16, u8, u8, u32 | `0x102cba70`; `0x10253970`; `0x10253970`; `0x10253970` |
| 0x92 | `0x1003efdb` |  | u32, str, str, u16, str, str, str | `0x10253970`; `0x10253970`; `0x10253970`; `0x10253970` |
| 0x5f | `0x1003f178` |  | — | `0x10259630` QueryParams(void); `0x10259650` ~QueryParams(void) |
| 0x3e | `0x1003f1b9` | yes | — | `0x10048710` |
| 0x1e | `0x1003f1c7` |  | — | `0x1001c410`; `0x1007e290`; `0x1003c590`; `0x10082390`; str:Reconnecting... |
| 0x3b | `0x1003f201` | yes | — | `0x10043440` |
| 0x34 | `0x1003f20f` |  | vint | `0x10062600` |
| 0x33 | `0x1003f25b` |  | vint, vint, u8, u32 | `0x10042450`; `0x10061680`; `0x10078680`; `0x1006ca30` |
| 0x35 | `0x1003f3ad` |  | vint, vint, u8, u32 | `0x10042450`; `0x10063010` |
| 0x26 | `0x1003f440` | yes | — | `0x100467a0`; `0x1004bda0` |
| 0x61 | `0x1003f45a` |  | — | `0x10061620` |
| 0x12, 0x14 | `0x1003f462` |  | — | `0x100478b0` |
| 0xc9 | `0x1003f47b` |  | — | `0x10047bd0` |
| 0xca | `0x1003f489` |  | — | `0x10047580` |
| 0x20 | `0x1003f497` |  | u16, vint, vint | `0x10046420`; `0x10078810`; `0x1007c560` |
| 0xcb | `0x1003f67f` |  | — | `0x100471d0` |
| 0xf1 | `0x1003f68d` |  | — | `0x1004b610` |
| 0xd8 | `0x1003f69b` |  | — | `0x100451f0` |
| 0x66 | `0x1003f6a9` |  | vint, u8 | `0x10078510` |
| 0x8 | `0x1003f882` |  | — | `0x1004a730` |
| 0x7 | `0x1003f890` | yes | — | `0x10048a00` |
| 0xcd | `0x1003f89e` | yes | — | `0x1007c560` |
| 0x21 | `0x1003f8af` | yes | — | `0x1004b350` |
| 0x22 | `0x1003f8bd` |  | u16, vint, u16, vint, vint | `0x10087080` GetCurStatCid(void) |
| 0x24 | `0x1003fac7` |  | vint, vint | `0x10078b60`; `0x1004bda0` |
| 0x9 | `0x1003fb29` | yes | vint, vint | `0x1005c1f0`; `0x1004bda0` |
| 0xa | `0x1003fb99` |  | — | `0x100483a0`; `0x1004bda0` |
| 0x11 | `0x1003fbae` | yes | — | `0x10047f40`; `0x1004bda0` |
| 0x2c | `0x1003fbc3` |  | u16 | `0x1003d7b0` |
| 0x39 | `0x1003fc02` |  | u8, u32, u32 | `0x10247800` void __cdecl InternalBugPrinter(char const *, ...); str:Invalid argument: %s | Unexpected call to DoIrqCommand() |
| 0x3f | `0x1003fd8a` |  | u16, str | `0x10247800` void __cdecl InternalBugPrinter(char const *, ...); str:Received unexpected expansion list |
| 0x29 | `0x1003fe66` |  | vint | `0x1003d7b0` |
| 0x98 | `0x1003feab` |  | — | `0x10043c70` |
| 0x16 | `0x1003feb9` | yes | — | — |
| 0x90 | `0x1003fecb` |  | u32, u32 | `0x1028f540` Now(void); `0x1028fad0` TimeMinus(struct timeval, struct timeval); str:Round trip ping-pong took %.2g seconds. |
| 0x8f | `0x1003ff4b` |  | — | `0x10039480` |
| 0x18 | `0x1003ff61` | yes | vint | `0x100613d0`; `0x1005ba00`; `0x10078a50`; `0x1004bda0` |
| 0x68 | `0x1003ffc8` |  | vint, vint | `0x1006ac70`; `0x1005ba80`; `0x10247af0`; `0x10389e85` |
| 0xe | `0x100400fe` | yes | — | `0x10042f60` |
| 0xff | `0x1004010c` |  | u32, u32 | `0x10077940` |
| 0x6d | `0x1004016e` |  | — | `0x100389c0`; `0x1003d6e0`; `0x10044550` |
| 0x6c | `0x10040194` |  | — | `0x100439b0` |
| 0x25 | `0x100401a2` |  | — | `0x10043ee0` |
| 0xf0 | `0x100401b0` |  | — | `0x100425b0` |
| 0x27 | `0x100401be` |  | rd_str | `0x100389c0`; `0x1003d6e0`; `0x100831e0` |
| 0xa7 | `0x100401fe` |  | rd_str, rd_str | `0x100389c0`; `0x1003d6e0`; `0x100831e0` |
| 0xb0 | `0x1004024a` |  | rd_str | `0x10280c60` DMString(char const *); `0x10281ef0` operator+=(char const *) |
| 0xb4 | `0x100402ff` |  | rd_str | `0x100389c0`; `0x1003d6e0`; `0x100830c0` |
| 0x84 | `0x1004033a` |  | rd_str, rd_str, u8 | `0x100389c0`; `0x1003d6e0`; `0x1003d6e0`; `0x10253970` |
| 0xfe | `0x100403fe` |  | — | `0x10042d20` |
| 0xa8 | `0x1004040c` |  | rd_str, rd_str | `0x1027aa90` StringToParams(char const *, struct IParam **, int |
| 0xa9 | `0x100404b6` |  | — | `0x100389c0`; `0x1003d6e0`; `0x10045430` |
| 0xb1 | `0x100404dc` |  | rd_str, rd_str | `0x100389c0`; `0x1003d6e0`; `0x10083b00` |
| 0xb2 | `0x10040528` |  | rd_str, u8 | `0x100389c0`; `0x1003d6e0`; `0x10083b80` |
| 0xfc | `0x10040587` |  | rd_str, rd_str, u16, u32 | `0x102b8330`; `0x10039480`; `0x102b85c0` |
| 0xfd | `0x100406c5` |  | — | `0x10044ca0` |
| 0x101 | `0x100406d3` |  | u32, u8, u32 | `0x103883dd`; `0x1003a490`; `0x1007d620`; `0x10026da0` |
| 0xe3 | `0x100407e6` |  | u32, u8, rd_str | `0x100389c0`; `0x1003d6e0`; `0x10079f30` |
| 0xb6 | `0x10040877` |  | str | — |
| 0x6a | `0x100408a9` | yes | — | `0x10044f60` |
| 0x2f | `0x100408b7` |  | vint | `0x100649b0` |
| 0x30 | `0x10040901` |  | vint | `0x100648a0` |
| 0x31 | `0x1004094b` |  | vint | `0x10078640` |
| 0x32 | `0x1004099b` |  | vint | `0x10078600` |
| 0x6e | `0x100409eb` |  | vint | `0x100648a0`; `0x100632d0` |
| 0x6f | `0x10040a4b` |  | vint | `0x100649b0`; `0x10063730` |
| 0x87 | `0x10040aab` |  | vint | `0x10064770` |
| 0x86 | `0x10040afb` |  | vint, vint | `0x10078810` |
| 0xc7 | `0x10040b54` |  | u8, u32, u16, u32, u32 | `0x1006afa0`; `0x10078a50`; `0x10078ad0`; `0x10078b00` |
| 0x37 | `0x10040c9c` | yes | u32, u32 | `0x1007e4c0` |
| 0x38 | `0x10040dff` | yes | vint, u16, u16, u16, u16 | `0x10078680`; `0x100749b0` |
| 0x70 | `0x10040eb3` |  | u8 | `0x100755d0`; `0x1004c090` |
| 0x13 | `0x10040ee6` |  | — | `0x1001d410` |
| 0xb5 | `0x10040ef5` |  | — | `0x10044130` |
| 0x9c | `0x10040f03` |  | str, str | `0x10015600` |
| 0x9d | `0x10040f4c` |  | — | `0x10043110` |
| 0x0 | `0x10040f5a` |  | — | `0x10044300` |
| 0x100 | `0x10040f68` |  | u8, u32, strDM, strDM, strDM | `0x10281190` ~DMString(void); `0x10281190` ~DMString(void); `0x10281190` ~DMString(void); `0x10280be0` DMString(struct DMString const &); `0x10280be0` DMString(struct DMString const &) |

## Client -> server (`Slink`/server dispatch, entry `0x101da1f0`, jump table `0x101db490`)

Phase 2 table covers opcodes `0x02..0xf5`; opcodes `0xfc`, `0xfd`, `0x100`, `0x101` are handled by branches outside the table, and all others hit the default "Unexpected message" handler `0x101db3f8`.

| Opcode | Handler | Observed | Direct reads (in order) | Notable callees / strings |
|---:|---:|:---:|---|---|
| 0x77 | `0x101da283` |  | str | `0x102b8330`; `0x10248230`; `0x101c47d0`; `0x102b85c0` |
| 0x3c | `0x101da328` |  | — | `0x101d4060` |
| 0x78 | `0x101da334` |  | — | `0x101cad80`; `0x10200980`; `0x101ea340`; `0x101ea340` |
| 0x6a | `0x101da3bd` |  | u8, u32 | `0x101cad80`; `0x101d23a0`; `0x101ea340` |
| 0x6b | `0x101da424` |  | — | `0x101d6650` |
| 0x69 | `0x101da430` |  | u8 | `0x101cad80`; `0x101ca720`; `0x101ca760` |
| 0x62 | `0x101da48b` |  | u32 | `0x101cad80`; `0x101d9680`; `0x1016f8d0` |
| 0x92 | `0x101da4fa` |  | u32, rd_str | `0x101cad80`; `0x101ef460`; `0x1024d690`; `0x101302d0` |
| 0xa9 | `0x101da55e` |  | rd_str, u32 | `0x101cad80`; `0x101ef460`; `0x1024d690`; `0x10182950` |
| 0x63 | `0x101da5cd` |  | str, u32, u32 | `0x101cad80`; `0x1016c2e0` |
| 0x64 | `0x101da647` |  | str, u32, u32 | `0x101cad80`; `0x1016c3b0` |
| 0x5f | `0x101da6c1` |  | u16, u32 | `0x1016b630`; `0x10249a00`; `0x1016b630` |
| 0x2 | `0x101da751` |  | — | `0x101cb820`; `0x101d42d0`; `0x101cad80` |
| 0xd1 | `0x101da795` |  | — | `0x101cb820`; `0x101cad80`; `0x101a6c30` |
| 0xd7 | `0x101da7ef` |  | — | `0x101cb820`; `0x101cad80`; `0x101a7100` |
| 0xf5 | `0x101da831` |  | — | `0x101cb820`; `0x101cad80`; `0x101a6d80` |
| 0x81 | `0x101da876` |  | str | `0x101cb820`; `0x101ef480`; `0x101cebf0`; `0x101cad80` |
| 0x7c | `0x101da901` |  | u32, str | `0x101cb820`; `0x101cad80`; `0x1015c7b0`; `0x101cad80` |
| 0x3f | `0x101da9b8` |  | — | `0x101cb820`; `0x101d2fa0` |
| 0x39 | `0x101da9d5` |  | — | `0x101cb820`; `0x101d3e10` |
| 0x3 | `0x101da9f2` |  | — | `0x101ca720`; `0x101ca760` |
| 0x4 | `0x101daa08` |  | u32 | `0x101e6130` |
| 0x67 | `0x101daa2e` |  | u32 | `0x102b8330`; `0x10203b40`; `0x101e1b80`; `0x101c47d0` |
| 0xb | `0x101dab42` | yes | u32 | `0x101e6130` |
| 0x73 | `0x101dab8a` |  | u32 | `0x101cad80`; `0x1024d690`; `0x1010ece0` |
| 0x23 | `0x101dac0e` |  | u32 | `0x101e1b80` |
| 0xc | `0x101dac39` |  | u32 | `0x101e1b80` |
| 0x5 | `0x101dac86` |  | u32 | `0x101e7500` |
| 0x3d | `0x101dacac` |  | u32 | `0x101e7500` |
| 0x85 | `0x101dacf4` |  | u32 | `0x101fed30`; `0x102b8330`; `0x101fed50`; `0x101e1b80` |
| 0x10 | `0x101daddd` |  | — | `0x101d5dd0` |
| 0x2d | `0x101dade9` |  | u32, str | `0x101cad80`; `0x1015c620` |
| 0xd | `0x101dae48` | yes | u16 | `0x101cad80`; `0x102b8330`; `0x101c47d0`; `0x101ca900` |
| 0x16 | `0x101daed0` |  | — | `0x101cb820`; `0x102b8330` |
| 0x8f | `0x101daefa` |  | — | `0x101cb820`; `0x101cad80`; `0x101c47d0` |
| 0x17 | `0x101daf30` |  | u16 | `0x101cad80` |
| 0x19 | `0x101dafa5` | yes | — | `0x101cad80`; `0x102b8330`; `0x1024d850`; `0x10202e00` |
| 0x1e | `0x101db064` |  | — | `0x101cb930` |
| 0x9b | `0x101db072` |  | u32, u8 | `0x10058890` ByondLib(void); `0x10280be0` DMString(struct DMString const &); `0x10287590` IsEmpty(void) const; `0x10280be0` DMString(struct DMString const &); `0x10281190` ~DMString(void) |
| 0x1d | `0x101db17b` |  | — | `0x101cb820`; `0x101d2570`; `0x101e4870` |
| 0x2a | `0x101db1ab` |  | — | `0x10242ca0` char const * __cdecl GetConfig(char const *, char  |
| 0xb5 | `0x101db244` |  | — | `0x101cb820`; `0x101d2570`; `0x101d5490` |
| 0xb7 | `0x101db272` | yes | — | `0x101df1e0` |
| 0x3a | `0x101db280` |  | str | `0x101cb820`; `0x101cad80`; `0x101ef480`; `0x1024d690` |
| 0xfc, 0xfc | `0x101db368` |  | u16, u16, u32 | `0x10247800` void __cdecl InternalBugPrinter(char const *, ...); str:Unexpected message %hu,%u |
| 0xfd | `0x101db457` |  | — | `0x101d5790` |
| 0x100 | `0x101db460` |  | — | `0x101dff60` |
| 0x101 | `0x101db469` |  | — | `0x101d5a40` |
| 0x90 | `0x101db473` |  | — | `0x10388429` |
