import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';


class MarqueeText extends StatefulWidget {
  final String text;
  final TextStyle style;
  final Duration scrollDuration;

  const MarqueeText({
    super.key,
    required this.text,
    required this.style,
    this.scrollDuration = const Duration(milliseconds: 5000),
  });

  @override
  State<MarqueeText> createState() => _MarqueeTextState();
}

class _MarqueeTextState extends State<MarqueeText> with SingleTickerProviderStateMixin {
  AnimationController? _controller;
  double _scrollDistance = 0;
  double? _configuredMaxWidth;
  bool _syncScheduled = false;
  static const _gap = 32.0;

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(covariant MarqueeText oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.text != widget.text || oldWidget.style != widget.style) {
      _controller?.dispose();
      _controller = null;
      _configuredMaxWidth = null;
      _syncScheduled = false;
    }
  }

  double _measureTextWidth() {
    final painter = TextPainter(
      text: TextSpan(text: widget.text, style: widget.style),
      maxLines: 1,
      textDirection: TextDirection.ltr,
    )..layout();
    return painter.width;
  }

  bool _needsMarquee(double maxWidth) => _measureTextWidth() > maxWidth + 1;

  void _scheduleSync(double maxWidth) {
    if (_configuredMaxWidth == maxWidth && _syncScheduled) return;
    _configuredMaxWidth = maxWidth;
    if (_syncScheduled) return;
    _syncScheduled = true;

    SchedulerBinding.instance.addPostFrameCallback((_) {
      _syncScheduled = false;
      if (!mounted) return;

      final width = _configuredMaxWidth;
      if (width == null || !width.isFinite || width <= 0) return;

      final shouldScroll = _needsMarquee(width);

      if (!shouldScroll) {
        if (_controller != null) {
          _controller!.dispose();
          _controller = null;
          setState(() {});
        }
        return;
      }

      if (_controller != null) return;

      _scrollDistance = _measureTextWidth() + _gap;
      _controller = AnimationController(vsync: this, duration: widget.scrollDuration)..repeat();
      setState(() {});
    });
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final maxWidth = constraints.maxWidth;
        if (maxWidth.isFinite && maxWidth > 0) {
          _scheduleSync(maxWidth);
        }

        final shouldScroll = maxWidth.isFinite && maxWidth > 0 && _needsMarquee(maxWidth);

        if (!shouldScroll || _controller == null) {
          return Text(
            widget.text,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: widget.style,
          );
        }

        return ClipRect(
          child: AnimatedBuilder(
            animation: _controller!,
            builder: (context, child) {
              return Transform.translate(
                offset: Offset(-_controller!.value * _scrollDistance, 0),
                child: Row(
                  children: [
                    Text(widget.text, maxLines: 1, style: widget.style),
                    const SizedBox(width: _gap),
                    Text(widget.text, maxLines: 1, style: widget.style),
                  ],
                ),
              );
            },
          ),
        );
      },
    );
  }
}
