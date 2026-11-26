{{-- <style>
    #crs-canvas {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        z-index: 0;
        pointer-events: none
    }

    body.fi-body {
        background: #050e1a !important
    }

    .fi-simple-layout {
        background: transparent !important;
        position: relative;
        z-index: 1
    }

    .fi-simple-main {
        background: transparent !important;
        border: 1px solid rgba(55, 138, 221, 0.2) !important;
        border-radius: 20px !important;
        box-shadow: none !important
    }

    .fi-simple-header-heading {
        color: white !important
    }

    .fi-logo {
        display: none !important
    }

    .fi-input-wrp {
        background: transparent !important;
        border: 1px solid rgba(55, 138, 221, 0.25) !important;
        border-radius: 10px !important;
        box-shadow: none !important
    }

    .fi-input {
        background: transparent !important;
        color: white !important
    }

    .fi-input:-webkit-autofill,
    .fi-input:-webkit-autofill:hover,
    .fi-input:-webkit-autofill:focus {
        -webkit-box-shadow: 0 0 0px 1000px #071525 inset !important;
        -webkit-text-fill-color: white !important
    }

    .fi-input::placeholder {
        color: #3a5f8a !important
    }

    .fi-fo-field-wrp-label .text-sm {
        color: #8ab0d8 !important
    }

    .fi-btn-color-primary {
        background: rgba(45, 109, 232, 0.9) !important;
        border: none !important;
        color: white !important
    }

    .fi-link {
        color: #4a7fc1 !important
    }

    .fi-checkbox-input {
        border-color: rgba(55, 138, 221, 0.3) !important
    }
</style>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        var canvas = document.createElement("canvas");
        canvas.id = "crs-canvas";
        document.body.appendChild(canvas);
        var ctx = canvas.getContext("2d");

        function resize() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight
        }
        resize();
        window.addEventListener("resize", resize);
        var pts = Array.from({
            length: 80
        }, function() {
            return {
                x: Math.random() * canvas.width,
                y: Math.random() * canvas.height,
                r: Math.random() * 1.8 + 0.4,
                vx: (Math.random() - 0.5) * 0.4,
                vy: (Math.random() - 0.5) * 0.4,
                a: Math.random() * 0.6 + 0.2
            }
        });

        function draw() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            var g = ctx.createRadialGradient(canvas.width * .6, canvas.height * .4, 0, canvas.width * .6, canvas
                .height * .4, canvas.width * .8);
            g.addColorStop(0, "#0d2847");
            g.addColorStop(.5, "#071525");
            g.addColorStop(1, "#050e1a");
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            pts.forEach(function(p) {
                p.x += p.vx;
                p.y += p.vy;
                if (p.x < 0) p.x = canvas.width;
                if (p.x > canvas.width) p.x = 0;
                if (p.y < 0) p.y = canvas.height;
                if (p.y > canvas.height) p.y = 0;
                ctx.beginPath();
                ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                ctx.fillStyle = "rgba(55,138,221," + p.a + ")";
                ctx.fill();
            });
            pts.forEach(function(p, i) {
                for (var j = i + 1; j < pts.length; j++) {
                    var dx = p.x - pts[j].x,
                        dy = p.y - pts[j].y,
                        d = Math.sqrt(dx * dx + dy * dy);
                    if (d < 100) {
                        ctx.beginPath();
                        ctx.moveTo(p.x, p.y);
                        ctx.lineTo(pts[j].x, pts[j].y);
                        ctx.strokeStyle = "rgba(55,138,221," + (0.15 * (1 - d / 100)) + ")";
                        ctx.lineWidth = .5;
                        ctx.stroke();
                    }
                }
            });
            requestAnimationFrame(draw);
        }
        draw();
    });
</script> --}}
