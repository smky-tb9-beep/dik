import 'package:flutter/material.dart';
import '../services/api_client.dart';

/// The pictures of a job or notice, one under the other; a tap opens one full size.
List<Widget> postPictures(BuildContext context, DisApiClient api, List<String> files, bool ur) => [
      for (final (i, f) in files.indexed)
        Semantics(
          button: true,
          label: ur ? 'تصویر ${i + 1}' : 'Picture ${i + 1}',
          child: GestureDetector(
            onTap: () => openPicture(context, api, f),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: ConstrainedBox(constraints: const BoxConstraints(maxHeight: 420), child: postPicture(api, f)),
            ),
          ),
        ),
    ];

void openPicture(BuildContext context, DisApiClient api, String file) =>
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => _PictureScreen(api: api, file: file)));

/// A picture of a job or notice. The login goes along because a waiting one's pictures are only for its poster.
Widget postPicture(DisApiClient api, String file, {double? size}) => Image.network(
      api.photoUrl(file),
      headers: api.photoHeaders,
      width: size,
      height: size,
      fit: size == null ? BoxFit.contain : BoxFit.cover,
      errorBuilder: (_, _, _) => SizedBox(width: size, height: size ?? 80, child: const Center(child: Icon(Icons.broken_image_outlined))),
    );

/// Full size, with pinch to zoom: newspaper print is small.
class _PictureScreen extends StatelessWidget {
  final DisApiClient api;
  final String file;
  const _PictureScreen({required this.api, required this.file});

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white),
        body: InteractiveViewer(maxScale: 6, child: Center(child: postPicture(api, file))),
      );
}
