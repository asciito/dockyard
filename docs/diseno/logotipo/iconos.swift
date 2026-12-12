import CoreGraphics
import Foundation
import ImageIO
import UniformTypeIdentifiers

// Builds every icon from the whale logo: swift docs/diseno/logotipo/iconos.swift docs/diseno/logotipo/ballena.png <outdir>
let args = CommandLine.arguments
let master = URL(fileURLWithPath: args[1])
let out = URL(fileURLWithPath: args[2])
try? FileManager.default.createDirectory(at: out, withIntermediateDirectories: true)

let space = CGColorSpace(name: CGColorSpace.sRGB)!

func load(_ url: URL) -> CGImage {
    let src = CGImageSourceCreateWithURL(url as CFURL, nil)!
    return CGImageSourceCreateImageAtIndex(src, 0, nil)!
}

func context(_ w: Int, _ h: Int) -> CGContext {
    let c = CGContext(data: nil, width: w, height: h, bitsPerComponent: 8, bytesPerRow: 0, space: space,
                      bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue)!
    c.interpolationQuality = .high
    c.setShouldAntialias(true)
    return c
}

func save(_ img: CGImage, _ name: String) {
    let url = out.appendingPathComponent(name)
    let dest = CGImageDestinationCreateWithURL(url as CFURL, UTType.png.identifier as CFString, 1, nil)!
    CGImageDestinationAddImage(dest, img, nil)
    CGImageDestinationFinalize(dest)
}

/// The whale, trimmed to its alpha and with the near-opaque body made fully opaque
/// (the background removal left it at ~253/255).
func cleanWhale(_ src: CGImage) -> CGImage {
    let w = src.width, h = src.height
    let c = context(w, h)
    c.draw(src, in: CGRect(x: 0, y: 0, width: w, height: h))
    let bpr = c.bytesPerRow
    let data = c.data!.bindMemory(to: UInt8.self, capacity: bpr * h)
    var minX = w, minY = h, maxX = 0, maxY = 0
    for y in 0..<h {
        for x in 0..<w {
            let i = y * bpr + x * 4
            let a = data[i + 3]
            if a >= 245 && a < 255 {
                // un-premultiply and make opaque
                let f = 255.0 / Double(a)
                data[i] = UInt8(min(255, Double(data[i]) * f))
                data[i + 1] = UInt8(min(255, Double(data[i + 1]) * f))
                data[i + 2] = UInt8(min(255, Double(data[i + 2]) * f))
                data[i + 3] = 255
            }
            if a > 8 {
                minX = min(minX, x); maxX = max(maxX, x); minY = min(minY, y); maxY = max(maxY, y)
            }
        }
    }
    let full = c.makeImage()!
    // CGContext rows are top-down in memory; cropping uses the same top-left origin.
    return full.cropping(to: CGRect(x: minX, y: minY, width: maxX - minX + 1, height: maxY - minY + 1))!
}

func resized(_ img: CGImage, width: Int) -> CGImage {
    let height = Int((Double(img.height) * Double(width) / Double(img.width)).rounded())
    let c = context(width, height)
    c.draw(img, in: CGRect(x: 0, y: 0, width: width, height: height))
    return c.makeImage()!
}

/// Apple-like icon shape: a superellipse (n = 5) filling `rect`.
func squircle(_ rect: CGRect) -> CGPath {
    let p = CGMutablePath()
    let n = 5.0, steps = 1440
    for s in 0...steps {
        let t = Double(s) / Double(steps) * 2 * .pi
        let ct = cos(t), st = sin(t)
        let x = pow(abs(ct), 2 / n) * (ct < 0 ? -1 : 1)
        let y = pow(abs(st), 2 / n) * (st < 0 ? -1 : 1)
        let pt = CGPoint(x: rect.midX + x * rect.width / 2, y: rect.midY + y * rect.height / 2)
        s == 0 ? p.move(to: pt) : p.addLine(to: pt)
    }
    p.closeSubpath()
    return p
}

func rgb(_ hex: Int, _ a: CGFloat = 1) -> CGColor {
    CGColor(colorSpace: space, components: [CGFloat((hex >> 16) & 0xFF) / 255, CGFloat((hex >> 8) & 0xFF) / 255, CGFloat(hex & 0xFF) / 255, a])!
}

let whale = cleanWhale(load(master))
save(whale, "ballena.png")
save(resized(whale, width: 56), "logo-small.png") // 2x of the 28 px wide sidebar logo

// App icon: 1024 canvas, 824 tile (Apple's macOS grid), off-white with a soft shadow.
func appIcon() -> CGImage {
    let size = 1024
    let c = context(size, size)
    let tile = CGRect(x: 100, y: 100, width: 824, height: 824)
    let shape = squircle(tile)

    c.saveGState()
    c.setShadow(offset: CGSize(width: 0, height: -10), blur: 20, color: rgb(0x000000, 0.28))
    c.addPath(shape); c.setFillColor(rgb(0xf4f5f8)); c.fillPath()
    c.restoreGState()

    c.saveGState()
    c.addPath(shape); c.clip()
    let grad = CGGradient(colorsSpace: space, colors: [rgb(0xfdfdfe), rgb(0xe9ebf2)] as CFArray, locations: [0, 1])!
    c.drawLinearGradient(grad, start: CGPoint(x: 0, y: tile.maxY), end: CGPoint(x: 0, y: tile.minY), options: [])

    let whaleWidth = 660.0
    let whaleHeight = Double(whale.height) * whaleWidth / Double(whale.width)
    let wx = 512 - whaleWidth / 2
    let wy = 512 - whaleHeight / 2 + 6

    // Contact shadow under the belly, like the wordmark render.
    c.saveGState()
    let shadowRect = CGRect(x: wx + whaleWidth * 0.12, y: wy - 18, width: whaleWidth * 0.62, height: 44)
    let sg = CGGradient(colorsSpace: space, colors: [rgb(0x1b2a6b, 0.22), rgb(0x1b2a6b, 0)] as CFArray, locations: [0, 1])!
    c.translateBy(x: shadowRect.midX, y: shadowRect.midY)
    c.scaleBy(x: 1, y: shadowRect.height / shadowRect.width)
    c.drawRadialGradient(sg, startCenter: .zero, startRadius: 0, endCenter: .zero, endRadius: shadowRect.width / 2, options: [])
    c.restoreGState()

    c.draw(whale, in: CGRect(x: wx, y: wy, width: whaleWidth, height: whaleHeight))
    c.restoreGState()

    // Hairline edge so the tile holds on a light Dock.
    c.addPath(shape); c.setStrokeColor(rgb(0x000000, 0.06)); c.setLineWidth(2); c.strokePath()
    return c.makeImage()!
}

let icon = appIcon()
save(icon, "icon.png")

let iconset = out.appendingPathComponent("icon.iconset")
try? FileManager.default.createDirectory(at: iconset, withIntermediateDirectories: true)
for base in [16, 32, 128, 256, 512] {
    for scale in [1, 2] {
        let px = base * scale
        let c = context(px, px)
        c.draw(icon, in: CGRect(x: 0, y: 0, width: px, height: px))
        let name = scale == 1 ? "icon_\(base)x\(base).png" : "icon_\(base)x\(base)@2x.png"
        save(c.makeImage()!, "icon.iconset/\(name)")
    }
}

// Menu bar template: black silhouette with the eye cut out, 26x18 pt.
func template(scale: Int) -> CGImage {
    let w = 26 * scale, h = 18 * scale
    let c = context(w, h)
    let fitW = Double(w)
    let fitH = Double(whale.height) * fitW / Double(whale.width)
    let rect = CGRect(x: 0, y: (Double(h) - fitH) / 2, width: fitW, height: fitH)
    c.saveGState()
    c.clip(to: rect, mask: alphaMask(whale))
    c.setFillColor(rgb(0x000000)); c.fill(rect)
    c.restoreGState()
    // Eye: centre at (243, 220) of the trimmed whale (1152 x 589), top-left origin.
    let k = fitW / Double(whale.width)
    let ex = rect.minX + 243 * k
    let ey = rect.maxY - 220 * k
    let r = max(0.9 * Double(scale), 40 * k)
    c.setBlendMode(.clear)
    c.fillEllipse(in: CGRect(x: ex - r, y: ey - r, width: r * 2, height: r * 2))
    return c.makeImage()!
}

/// A grey image of the whale's alpha, to use as a clipping mask.
func alphaMask(_ img: CGImage) -> CGImage {
    let w = img.width, h = img.height
    let c = context(w, h)
    c.draw(img, in: CGRect(x: 0, y: 0, width: w, height: h))
    let bpr = c.bytesPerRow
    let data = c.data!.bindMemory(to: UInt8.self, capacity: bpr * h)
    let gray = CGColorSpaceCreateDeviceGray()
    let g = CGContext(data: nil, width: w, height: h, bitsPerComponent: 8, bytesPerRow: w, space: gray, bitmapInfo: CGImageAlphaInfo.none.rawValue)!
    let gd = g.data!.bindMemory(to: UInt8.self, capacity: w * h)
    for y in 0..<h { for x in 0..<w { gd[y * w + x] = data[y * bpr + x * 4 + 3] } }
    return g.makeImage()!
}

save(template(scale: 1), "menuBarIconTemplate.png")
save(template(scale: 2), "menuBarIconTemplate@2x.png")
print("whale \(whale.width)x\(whale.height)")
