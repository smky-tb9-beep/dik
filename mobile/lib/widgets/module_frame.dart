import 'dart:math';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import 'lehar_orb.dart';

/// Room under a module's list, so that its last row is not behind "Ask Lehar".
const moduleListEnd = 84.0;

/// One item of a submenu: value, label, and how many (null when not known).
typedef SubmenuItem = (String, String, int?);

/// The frame every module shares: coloured top with Back, title, Add, search and submenu; the list; "Ask Lehar".
class ModuleFrame extends StatelessWidget {
  final bool isUr;
  final List<SubmenuItem> submenu;
  final String selected;
  final ValueChanged<String>? onSelect;
  final TextEditingController? search;
  final ValueChanged<String>? onSearch;
  final String? searchHint;
  final VoidCallback? onAdd;
  final String? addLabel;
  final Widget child;

  const ModuleFrame({
    super.key,
    required this.isUr,
    this.submenu = const [],
    this.selected = '',
    this.onSelect,
    this.search,
    this.onSearch,
    this.searchHint,
    this.onAdd,
    this.addLabel,
    required this.child,
  });

  @override
  Widget build(BuildContext context) {
    final scope = ModuleScope.of(context)!;
    final soft = Colors.white.withValues(alpha: 0.95);
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Material(
            color: scope.style.color,
            child: SafeArea(
              bottom: false,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 4),
                    child: Row(
                      children: [
                        IconButton(tooltip: isUr ? 'واپس' : 'Back', onPressed: scope.onBack, icon: const Icon(Icons.arrow_back_rounded, color: Colors.white)),
                        Expanded(
                          child: Semantics(
                            header: true,
                            child: Text(scope.style.title(isUr), maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w800)),
                          ),
                        ),
                        if (onAdd != null) IconButton(tooltip: addLabel, onPressed: onAdd, icon: const Icon(Icons.add_rounded, color: Colors.white)),
                      ],
                    ),
                  ),
                  if (search != null)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 6),
                      child: TextField(
                        controller: search,
                        maxLength: 100,
                        cursorColor: Colors.white,
                        style: const TextStyle(color: Colors.white, fontSize: 15),
                        textInputAction: TextInputAction.search,
                        onChanged: onSearch,
                        decoration: InputDecoration(
                          hintText: searchHint,
                          hintStyle: TextStyle(color: soft, fontSize: 14.5),
                          prefixIcon: Icon(Icons.search_rounded, color: soft),
                          suffixIcon: ValueListenableBuilder(
                            valueListenable: search!,
                            builder: (_, v, _) => v.text.isEmpty
                                ? const SizedBox()
                                : IconButton(
                                    tooltip: isUr ? 'مٹائیں' : 'Clear',
                                    icon: const Icon(Icons.close_rounded, color: Colors.white, size: 20),
                                    onPressed: () {
                                      search!.clear();
                                      onSearch?.call('');
                                    },
                                  ),
                          ),
                          counterText: '',
                          filled: true,
                          fillColor: Colors.black.withValues(alpha: 0.16),
                          contentPadding: const EdgeInsets.symmetric(vertical: 12),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: BorderSide.none),
                          enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: BorderSide.none),
                          focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: Colors.white)),
                        ),
                      ),
                    ),
                  if (submenu.isNotEmpty)
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: 6),
                      child: Row(
                        children: [
                          for (final (value, label, count) in submenu)
                            Semantics(
                              button: true,
                              selected: value == selected,
                              child: InkWell(
                                onTap: () => onSelect?.call(value),
                                child: Container(
                                  constraints: const BoxConstraints(minHeight: 46),
                                  alignment: Alignment.center,
                                  padding: const EdgeInsets.fromLTRB(10, 3, 10, 0),
                                  decoration: BoxDecoration(border: Border(bottom: BorderSide(width: 3, color: value == selected ? Colors.white : Colors.transparent))),
                                  child: Text(
                                    count == null ? label : '$label $count',
                                    style: TextStyle(fontSize: 14, fontWeight: value == selected ? FontWeight.w800 : FontWeight.w600, color: value == selected ? Colors.white : soft),
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
                    )
                  else
                    const SizedBox(height: 6),
                ],
              ),
            ),
          ),
          Expanded(
            child: Padding(
              // the bottom bar without the part above it where only the orb is; the phone's own buttons are in the padding
              padding: EdgeInsets.only(bottom: max(78, MediaQuery.paddingOf(context).bottom - 20)),
              child: Stack(
                children: [
                  Positioned.fill(child: child),
                  PositionedDirectional(end: 14, bottom: 14, child: MediaQuery.withClampedTextScaling(maxScaleFactor: 1.2, child: _AskLehar(isUr: isUr, onTap: scope.onAskLehar))), // clear of the orb in the bar
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Always Lehar's green, whatever the module's colour is.
class _AskLehar extends StatelessWidget {
  final bool isUr;
  final VoidCallback onTap;
  const _AskLehar({required this.isUr, required this.onTap});

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        child: Material(
          color: DisColors.brand,
          elevation: 3,
          borderRadius: BorderRadius.circular(24),
          child: InkWell(
            borderRadius: BorderRadius.circular(24),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(8, 8, 16, 8),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 8,
                children: [
                  const LeharOrb(size: 30),
                  Text(isUr ? 'لہر سے پوچھیں' : 'Ask Lehar', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 14)),
                ],
              ),
            ),
          ),
        ),
      );
}

/// A menu of modules, two to a row. [line] is the live line under a name; null leaves it out.
class ModuleTiles extends StatelessWidget {
  final bool isUr;
  final List<({String id, ModuleStyle style, String? line})> tiles;
  final ValueChanged<String> onOpen;
  const ModuleTiles({super.key, required this.isUr, required this.tiles, required this.onOpen});

  Widget _tile(BuildContext context, ({String id, ModuleStyle style, String? line}) t) {
    final theme = Theme.of(context);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () {
          HapticFeedback.selectionClick();
          onOpen(t.id);
        },
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(color: t.style.color, borderRadius: BorderRadius.circular(13)),
                child: Icon(t.style.icon, color: Colors.white, size: 22),
              ),
              const SizedBox(height: 10),
              Text(t.style.title(isUr), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
              if (t.line != null) ...[
                const SizedBox(height: 2),
                Text(t.line!, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 13)),
              ],
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => Column(
        children: [
          for (var i = 0; i < tiles.length; i += 2)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 10,
                  children: [
                    Expanded(child: _tile(context, tiles[i])),
                    Expanded(child: i + 1 < tiles.length ? _tile(context, tiles[i + 1]) : const SizedBox()),
                  ],
                ),
              ),
            ),
        ],
      );
}
