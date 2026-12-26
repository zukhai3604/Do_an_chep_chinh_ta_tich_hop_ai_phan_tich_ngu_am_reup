import 'dart:io';
import 'dart:ui' as ui;
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:path_provider/path_provider.dart';
import '../../core/constants/app_colors.dart';
import '../../utils/notification_helper.dart';

class CropImageScreen extends StatefulWidget {
  final File imageFile;

  const CropImageScreen({super.key, required this.imageFile});

  @override
  State<CropImageScreen> createState() => _CropImageScreenState();
}

class _CropImageScreenState extends State<CropImageScreen> {

  double _scale = 1.0;
  double _previousScale = 1.0;
  Offset _offset = Offset.zero;
  Offset _previousOffset = Offset.zero;

  bool _isProcessing = false;


  final double _cropBoxSize = 280.0;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        title: Text("Căn chỉnh ảnh", style: GoogleFonts.inter(color: Colors.white)),
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: const Icon(Icons.close, color: Colors.white),
          onPressed: () => Navigator.pop(context),
        ),
      ),
      body: Stack(
        children: [

          Center(
            child: GestureDetector(
              onScaleStart: (details) {
                _previousScale = _scale;
                _previousOffset = details.focalPoint;
              },
              onScaleUpdate: (details) {
                setState(() {

                  _scale = (_previousScale * details.scale).clamp(0.5, 4.0);
                  

                  final Offset delta = details.focalPoint - _previousOffset;
                  _previousOffset = details.focalPoint;
                  _offset += delta;
                });
              },
              child: Container(
                width: double.infinity,
                height: double.infinity,
                color: Colors.black,
                child: Transform(
                  alignment: Alignment.center,
                  transform: Matrix4.identity()
                    ..translate(_offset.dx, _offset.dy)
                    ..scale(_scale),
                  child: Image.file(
                    widget.imageFile,
                    fit: BoxFit.contain,
                  ),
                ),
              ),
            ),
          ),


          IgnorePointer(
            child: ColorFiltered(
              colorFilter: ColorFilter.mode(
                Colors.black.withOpacity(0.7),
                BlendMode.srcOut,
              ),
              child: Stack(
                children: [
                  Container(color: Colors.black),
                  Center(
                    child: Container(
                      width: _cropBoxSize,
                      height: _cropBoxSize,
                      decoration: BoxDecoration(
                        color: Colors.red,
                        borderRadius: BorderRadius.circular(16),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),


          Center(
            child: Container(
              width: _cropBoxSize,
              height: _cropBoxSize,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: AppColors.accent, width: 3),
              ),
            ),
          ),


          Positioned(
            bottom: 0,
            left: 0,
            right: 0,
            child: Container(
              padding: const EdgeInsets.all(24),
              decoration: BoxDecoration(
                color: AppColors.background.withOpacity(0.9),
                borderRadius: const BorderRadius.vertical(top: Radius.circular(32)),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Text(
                    "Dùng 2 ngón tay để Phóng to / Thu nhỏ",
                    style: TextStyle(color: AppColors.textSecondary, fontSize: 13),
                  ),
                  const SizedBox(height: 24),
                  Row(
                    children: [
                      Expanded(
                        child: SizedBox(
                          height: 56,
                          child: OutlinedButton(
                            onPressed: () => Navigator.pop(context),
                            style: OutlinedButton.styleFrom(
                              side: const BorderSide(color: AppColors.primary),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                            ),
                            child: const Text("Hủy", style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold)),
                          ),
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: SizedBox(
                          height: 56,
                          child: ElevatedButton(
                            onPressed: _isProcessing ? null : _cropImage,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.primary,
                              foregroundColor: Colors.white,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                            ),
                            child: _isProcessing
                                ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white))
                                : const Text("Xác nhận", style: TextStyle(fontWeight: FontWeight.bold)),
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }


  Future<void> _cropImage() async {
    setState(() => _isProcessing = true);

    try {

      final bytes = await widget.imageFile.readAsBytes();
      final ui.Codec codec = await ui.instantiateImageCodec(bytes);
      final ui.FrameInfo frameInfo = await codec.getNextFrame();
      final ui.Image image = frameInfo.image;


      const double outputSize = 500.0;
      final recorder = ui.PictureRecorder();
      final canvas = Canvas(recorder);
      final paint = Paint()..filterQuality = ui.FilterQuality.high;


      final path = Path()
        ..addRRect(RRect.fromRectAndRadius(
          Rect.fromLTWH(0, 0, outputSize, outputSize),
          const Radius.circular(16),
        ));
      canvas.clipPath(path);



      final screenWidth = MediaQuery.of(context).size.width;
      final screenHeight = MediaQuery.of(context).size.height;
      

      double imageScale;
      if (image.width / image.height > screenWidth / screenHeight) {
        imageScale = screenWidth / image.width;
      } else {
        imageScale = screenHeight / image.height;
      }


      final double centerX = screenWidth / 2;
      final double centerY = screenHeight / 2;



      canvas.translate(outputSize / 2, outputSize / 2);
      


      final double ratio = outputSize / _cropBoxSize;
      
      canvas.translate(_offset.dx * ratio, _offset.dy * ratio);
      canvas.scale(_scale * ratio * imageScale);
      

      canvas.drawImage(image, Offset(-image.width / 2, -image.height / 2), paint);


      final ui.Picture picture = recorder.endRecording();
      final ui.Image croppedImage = await picture.toImage(outputSize.toInt(), outputSize.toInt());
      final byteData = await croppedImage.toByteData(format: ui.ImageByteFormat.png);
      final buffer = byteData!.buffer.asUint8List();


      final tempDir = await getTemporaryDirectory();
      final File resultFile = File('${tempDir.path}/cropped_avatar_${DateTime.now().millisecondsSinceEpoch}.png');
      await resultFile.writeAsBytes(buffer);

      if (mounted) {
        Navigator.pop(context, resultFile);
      }
    } catch (e) {
      debugPrint("Crop error: $e");
      if (mounted) {
        NotificationHelper.showError(context, 'Lỗi khi xử lý ảnh');
      }
    } finally {
      if (mounted) setState(() => _isProcessing = false);
    }
  }
}
