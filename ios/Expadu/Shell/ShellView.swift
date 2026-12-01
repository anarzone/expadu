import Core
import DesignSystem
import SwiftUI

enum AppTab: String, CaseIterable, Identifiable {
    case today, paperwork, travel

    var id: String { rawValue }

    var title: String {
        switch self {
        case .today: "Today"
        case .paperwork: "Paperwork"
        case .travel: "Travel"
        }
    }

    var symbol: String {
        switch self {
        case .today: "house.fill"
        case .paperwork: "doc.text.fill"
        case .travel: "tram.fill"
        }
    }
}

/// What a page can ask of the shell: open Composer, show another section, or say how far it has scrolled.
struct ShellActions {
    var openComposer: () -> Void = {}
    var show: (AppTab) -> Void = { _ in }
    var scrolled: (CGFloat) -> Void = { _ in }
    /// Inside Composer: closes it, back to the page under it.
    var closeComposer: () -> Void = {}
}

extension EnvironmentValues {
    @Entry var shell = ShellActions()
    /// The section bar is folded to its circle: Travel puts Where to? beside it.
    @Entry var sectionBarCompact = false
    /// Where the bottom row (the section bar, Composer's button) starts on the screen: Travel's Where to?
    /// sits just over it while the bar is open.
    @Entry var sectionBarTop: CGFloat = 0
}

/// The phone shell: the brand, the bell and the account over each page; at the bottom a Liquid Glass
/// bar of sections that shrinks while you scroll down and grows back going up (as Instagram and
/// Apple's own apps), and the Composer button: a dark disc in a turning ring of the brand's
/// colours. Tap it to open Composer; hold it to say what you need.
struct ShellView: View {
    @Environment(Session.self) private var session
    @State private var tab = AppTab.today
    @State private var today = TodayModel()
    /// Plan a trip, its routes and the trip screen: one of each for the whole app, opened from
    /// Travel, Today or Composer alike.
    @State private var planner = TripPlanner()
    /// Pages any screen opens over the app (What Expadu knows).
    @State private var pages = Pages()
    @State private var compact = false
    @State private var lastOffset: CGFloat = 0
    @State private var composer: ComposerOpening?
    @State private var dictation = Dictation()
    @State private var talk = Talk.idle
    @State private var safeBottom: CGFloat = 0
    @State private var barTop: CGFloat = 0
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @Environment(\.scenePhase) private var scenePhase
    /// Gone to the background since the day was last read (iOS comes back through inactive).
    @State private var away = false

    /// The hold on the Composer button: listening, or about to cancel when the finger slides away.
    enum Talk: Equatable { case idle, listening, away }

    var body: some View {
        TabView(selection: $tab) {
            ForEach(AppTab.allCases) { section in
                Tab(value: section) {
                    Group {
                        switch section {
                        case .today: TodayView()
                        case .travel: TravelView()
                        // Paperwork keeps its own stack: a task opens over the header, the overview sits under it.
                        case .paperwork: PaperworkView(header: AnyView(ShellHeader(today: today)))
                        }
                    }
                    // Each page keeps room for the header and the bar; it scrolls under both.
                    // Travel is its line's colour to the top, with its own header (the canvas, 6 Nov).
                    .safeAreaInset(edge: .top, spacing: 0) {
                        if section == .today { ShellHeader(today: today) }
                    }
                    .safeAreaInset(edge: .bottom, spacing: 0) { Color.clear.frame(height: 52) }
                    .toolbarVisibility(.hidden, for: .tabBar)
                }
            }
        }
        .environment(today)
        .environment(planner)
        .environment(pages)
        .environment(\.sectionBarCompact, compact)
        .environment(\.sectionBarTop, barTop)
        // Travel keeps the bar folded, so the board, its search and its sheets have the room;
        // opened from its circle, it folds back after a moment.
        .onChange(of: tab, initial: true) { _, section in
            withAnimation(reduceMotion ? nil : .spring(duration: 0.4, bounce: 0.2)) { compact = section == .travel }
        }
        .task(id: compact) {
            guard tab == .travel, !compact else { return }
            // Long enough to read the tabs and reach one (QA, 1 Dec 2026: at 4 s it had folded again).
            try? await Task.sleep(for: .seconds(8))
            guard !Task.isCancelled, tab == .travel else { return }
            withAnimation(reduceMotion ? nil : .spring(duration: 0.4, bounce: 0.2)) { compact = true }
        }
        // From the trip's Live Activity: start the Leave card's way, or a new way from here.
        .onOpenURL { url in
            guard let link = DeepLink(url: url) else { return }
            switch link {
            case .tripStart:
                withAnimation(.snappy) { tab = .today }
                if let way = today.page?.leave?.ways.first {
                    // One tap, as Start trip everywhere: a trip running is replaced, with Undo; it opens at once.
                    Task { _ = await today.startTrip(session.api, way: way, opened: { planner.showTrip = true }) }
                } else {
                    Task { await today.findWay(session.api) }
                }
            case .tripNewWay:
                withAnimation(.snappy) { tab = .today }
                if today.page?.trip != nil {
                    planner.newRoutes = true
                    planner.showTrip = true
                }
            case .tripSteps, .tripMap:
                withAnimation(.snappy) { tab = .today }
                if today.page?.trip != nil {
                    planner.tripOpens = link == .tripMap ? .map : .steps
                    planner.showTrip = true
                }
            case .tripThere:
                withAnimation(.snappy) { tab = .today }
                if today.page?.trip != nil {
                    Task { await today.endTrip(session.api, arrived: true); planner.stopFollowing() }
                }
            case .today: withAnimation(.snappy) { tab = .today }
            case .travel: withAnimation(.snappy) { tab = .travel }
            case .paperwork: withAnimation(.snappy) { tab = .paperwork }
            case .lab: break
            }
        }
        .environment(\.shell, ShellActions(
            openComposer: { composer = ComposerOpening(words: nil) },
            show: { section in withAnimation(.snappy) { tab = section; compact = section == .travel } },
            scrolled: scrolled
        ))
        .background(Palette.canvas)
        .onGeometryChange(for: CGFloat.self) { $0.safeAreaInsets.bottom } action: { safeBottom = $0 }
        // On the page itself, so the glass bends what scrolls under it; set from the screen's own edge,
        // as the canvas: the bar 21pt up, the talk bubble 104pt.
        .overlay(alignment: .bottom) {
            GlassEffectContainer(spacing: 10) {
                HStack(alignment: .center, spacing: 10) {
                    SectionBar(selection: $tab, compact: $compact)
                    Spacer(minLength: 0)
                    ComposerButton(talk: $talk, dictation: dictation, open: { composer = ComposerOpening(words: $0) })
                }
            }
            .padding(.horizontal, 16)
            .padding(.bottom, max(0, 21 - safeBottom))
            .offset(y: max(0, safeBottom - 21))
            .onGeometryChange(for: CGFloat.self) { $0.frame(in: .global).minY } action: { barTop = $0 }
        }
        .overlay(alignment: .bottomTrailing) {
            if talk != .idle {
                TalkBubble(talk: talk, dictation: dictation)
                    .padding(.trailing, 16)
                    .padding(.bottom, max(0, 104 - safeBottom))
                    .transition(.scale(scale: 0.7, anchor: .bottomTrailing).combined(with: .opacity))
            }
        }
        .animation(reduceMotion ? nil : .spring(duration: 0.35, bounce: 0.3), value: talk)
        // Composer's column is printed while Today is open, so opening it never waits to draw.
        .task(id: ComposerScreen.posters(today).map(\.printKey)) {
            try? await Task.sleep(for: .seconds(1))
            ComposerColumn.prepare(ComposerScreen.posters(today))
        }
        // Composer opens out of its button and closes back into it (the canvas's bloom).
        .overlay {
            if let opening = composer {
                ComposerScreen(opening: opening.words)
                    .id(opening.id)
                    .environment(today)
                    .environment(planner)
                    .environment(pages)
                    .environment(\.shell, ShellActions(
                        openComposer: {},
                        show: { section in withAnimation(.snappy) { tab = section; compact = section == .travel } },
                        scrolled: { _ in },
                        closeComposer: { composer = nil }
                    ))
                    .transition(reduceMotion ? .opacity : .bloom(from: 31, x: -47, y: -52))
                    // Composer lifts its own box over the keyboard; the shell must not move the page for it.
                    .ignoresSafeArea(.keyboard)
                    .zIndex(20)
            }
        }
        .animation(reduceMotion ? nil : composer != nil ? ComposerMotion.glide(0.62) : ComposerMotion.ios(0.4), value: composer?.id)
        // Leave at, from Today's or the board's Leave row; Other routes opens Plan a trip once it has gone.
        .sheet(isPresented: $planner.leaveOpen, onDismiss: {
            if let leave = planner.otherRoutesFor { planner.otherRoutesFor = nil; planner.openPlan(leave) }
        }) {
            if let leave = today.page?.leave {
                LeaveSheet(leave: leave, otherWays: { planner.otherRoutesFor = leave; planner.leaveOpen = false })
                    .environment(planner)
                    .environment(today)
                    .presentationDetents([.height(300)])
                    .presentationBackground(Palette.surface)
                    .presentationCornerRadius(32)
            }
        }
        // The one Plan a trip and the one trip screen, over whichever page opened them.
        .fullScreenCover(isPresented: $planner.shown) {
            TripPlanView(planner: planner, station: planner.station, stationFavourite: planner.stationFavourite)
                .environment(planner)
                .environment(today)
                // Clear, so the page it opened over shows while it's swiped back (it draws its own).
                .presentationBackground(.clear)
        }
        // What Expadu knows, from the account menu, Composer's Remembered card or Today's How we rank.
        .fullScreenCover(isPresented: $pages.knows, onDismiss: {
            // Turned on or off, picks changed: Today as it now is.
            Task { await today.load(session.api, quietly: true, animated: Motion.spring) }
        }) {
            KnowsView()
                // Your routines on it are Today's.
                .environment(today)
                // Clear, so the page it opened over shows while it's swiped back (it draws its own).
                .presentationBackground(.clear)
        }
        // Settings › Notifications, from the account menu.
        .fullScreenCover(isPresented: $pages.notifications) {
            NotificationsView()
                .presentationBackground(.clear)
        }

        // Started: felt as the trip opens (the routes behind it close in the same moment, so it lives here).
        .sensoryFeedback(.success, trigger: planner.started)
        .fullScreenCover(isPresented: Binding(get: { planner.showTrip && today.page?.trip != nil }, set: { planner.showTrip = $0 })) {
            if let trip = today.page?.trip {
                TravelTrip(trip: trip).environment(planner).environment(today)
                    // Clear, so the page below shows while the trip is pulled down (it draws its own).
                    .presentationBackground(.clear)
            }
        }
        // One follower for the trip, wherever it shows (Today, the board, the trip screen, the Live
        // Activity): it starts with the trip and stops when the trip ends, anywhere.
        .onChange(of: today.page?.trip, initial: true) { _, trip in
            if let trip { planner.follow(trip) } else { planner.stopFollowing() }
        }
        // The phone's own notifications from the moments: scheduled at launch, and again on every return.
        .task {
            Notifier.shared.start()
            await Notifier.shared.sync(session.api)
        }
        // A tapped notification opens where it links.
        .onChange(of: Notifier.shared.opened) { _, link in
            guard let link else { return }
            Notifier.shared.opened = nil
            withAnimation(.snappy) { tab = link.hasPrefix("/travel") ? .travel : link.hasPrefix("/paperwork") ? .paperwork : .today }
        }
        // Back in the app: the day (and the trip) read again at once, so the app and the Lock Screen
        // say the same, never a trip there that has ended.
        .onChange(of: scenePhase) { _, now in
            if now == .background { away = true }
            guard now == .active, away else { return }
            away = false
            Task { await Notifier.shared.sync(session.api) }
            if today.page != nil { Task { await today.load(session.api, quietly: true) } }
        }
        // Trip sync: the tram they're really on, and the next one when a delay breaks a change.
        .task {
            let api = session.api
            planner.follower.departed = { leg, index, left in Task { await today.rideLeft(api, leg: leg, index: index, at: left) } }
            planner.follower.changeBroken = { leg, index, ready in Task { await today.catchNext(api, leg: leg, index: index, readyAt: ready) } }
        }
    }

    /// Down hides the bar's words to a circle; up, or the top of the page, brings them back.
    private func scrolled(_ offset: CGFloat) {
        guard tab != .travel else { return }
        let delta = offset - lastOffset
        lastOffset = offset
        let next: Bool? = offset < 40 ? false : delta > 6 ? true : delta < -6 ? false : nil
        guard let next, next != compact else { return }
        withAnimation(reduceMotion ? nil : .spring(duration: 0.4, bounce: 0.2)) { compact = next }
    }
}

/// Composer opened by a tap, or by letting go after saying something.
struct ComposerOpening: Identifiable {
    let id = UUID()
    let words: String?
}

/// The sections in a Liquid Glass capsule, as iOS 26's own tab bar: the current one sits in a lens;
/// press and slide along the bar and the lens follows the finger, a little larger, then settles on
/// the section it's let go over. Shrunk while scrolling down, only the current section shows, as a
/// glass circle that grows back when tapped.
private struct SectionBar: View {
    @Binding var selection: AppTab
    @Binding var compact: Bool
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    /// Where the finger is along the bar while it's pressed.
    @State private var finger: CGFloat?
    @State private var width: CGFloat = 290

    private let tabs = AppTab.allCases
    private var slot: CGFloat { width / CGFloat(tabs.count) }

    /// The section under the finger, else the current one.
    private var hovered: AppTab {
        guard let finger else { return selection }
        return tabs[min(tabs.count - 1, max(0, Int(finger / slot)))]
    }

    var body: some View {
        Group {
            if compact {
                Button { withAnimation(.spring(duration: 0.4, bounce: 0.2)) { compact = false } } label: {
                    Image(systemName: selection.symbol).font(.system(size: 19, weight: .medium))
                        .foregroundStyle(Palette.navTeal)
                        .frame(width: 48, height: 48).contentShape(.circle)
                }
                .buttonStyle(PressStyle())
                .accessibilityLabel("\(selection.title), show all sections")
            } else {
                ZStack(alignment: .leading) {
                    lens
                    HStack(spacing: 0) {
                        ForEach(tabs) { section in item(section) }
                    }
                }
                .onGeometryChange(for: CGFloat.self) { $0.size.width } action: { width = $0 }
                .contentShape(.capsule)
                .gesture(
                    DragGesture(minimumDistance: 0)
                        .onChanged { drag in
                            withAnimation(.interactiveSpring(response: 0.25, dampingFraction: 0.8)) { finger = drag.location.x }
                        }
                        .onEnded { drag in
                            let chosen = tabs[min(tabs.count - 1, max(0, Int(drag.location.x / slot)))]
                            withAnimation(reduceMotion ? nil : .spring(duration: 0.4, bounce: 0.3)) {
                                selection = chosen
                                finger = nil
                            }
                        }
                )
                .accessibilityElement(children: .contain)
            }
        }
        .padding(4)
        .frame(height: compact ? 56 : 62)
        .frame(maxWidth: compact ? 56 : 298)
        .glassEffect(.regular.interactive(), in: .capsule)
        .sensoryFeedback(.selection, trigger: hovered)
    }

    /// The lens: under the current section at rest; under the finger, larger, while pressed.
    private var lens: some View {
        let pressed = finger != nil
        let x = pressed ? min(max((finger ?? 0) - slot / 2, -4), width - slot + 4) : CGFloat(tabs.firstIndex(of: selection) ?? 0) * slot
        return Capsule()
            .fill(Color(hex: 0x787062, opacity: pressed ? 0.1 : 0.16))
            .glassEffect(pressed ? .regular.interactive() : .identity, in: .capsule)
            .frame(width: slot, height: 54)
            .scaleEffect(pressed ? 1.12 : 1)
            .offset(x: x)
            .allowsHitTesting(false)
    }

    private func item(_ section: AppTab) -> some View {
        let on = hovered == section
        return VStack(spacing: 2) {
            Image(systemName: section.symbol).font(.system(size: 19, weight: .medium)).frame(height: 24)
            Text(section.title).font(.system(size: 10, weight: on ? .semibold : .medium)).fixedSize()
        }
        .foregroundStyle(on ? Palette.navTeal : Palette.text)
        .scaleEffect(on && finger != nil ? 1.08 : 1)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(section.title)
        .accessibilityAddTraits(selection == section ? [.isButton, .isSelected] : .isButton)
        .accessibilityAction { selection = section }
    }
}

/// The canvas's Composer button (travel.css .round.fab): a dark disc in a 3pt ring of the brand's
/// colours with a soft glow. The ring turns slowly at rest; held, it grows to 112%, turns fast and
/// glows, while Dictation listens. Sliding 36pt away cancels; letting go sends what was said.
/// Composer's own look, wherever it's offered: dark ink, the white spark, and the turning ring of
/// the city's colours (cyan into the brand orange).
enum ComposerLook {
    static let ink = Color(hex: 0x1D1A14)

    static let stops: [Gradient.Stop] = [
        .init(color: Color(hex: 0xA6F2FB), location: 0), .init(color: Color(hex: 0x05BADD), location: 0.2),
        .init(color: Color(hex: 0x0B7F95), location: 0.38), .init(color: Color(hex: 0xFF3902), location: 0.6),
        .init(color: Color(hex: 0xFFB067), location: 0.78), .init(color: Color(hex: 0xA6F2FB), location: 1),
    ]

    static func ring(turn: Angle = .zero) -> AngularGradient {
        AngularGradient(stops: stops, center: .center, angle: turn)
    }

    /// The ring and its glow, drawn once; Core Animation turns them (Turning.swift).
    @MainActor static let ringImage: UIImage = picture(Circle().fill(ring()).frame(width: 62, height: 62))
    @MainActor static let glowImage: UIImage = picture(
        Circle().fill(ring()).frame(width: 70, height: 70).blur(radius: 11).frame(width: 120, height: 120))

    @MainActor private static func picture(_ view: some View) -> UIImage {
        let renderer = ImageRenderer(content: view)
        renderer.scale = 3
        return renderer.uiImage ?? UIImage()
    }
}

/// A way into Composer on a page ("Plan my day", "Ask Composer"): an ink button with the spark, its
/// corners the app's (no pills, 9 Nov), ringed in Composer's colours, turning as the Composer button's does.
struct AskComposerLabel: View {
    let title: String
    var height: CGFloat = 50
    @Environment(\.accessibilityReduceMotion) private var reduceMotion

    var body: some View {
        HStack(spacing: 8) {
            Image(.composerSpark).resizable().frame(width: 18, height: 18)
            Text(title).lineLimit(1).minimumScaleFactor(0.85)
        }
        .font(.geist(16, .semibold)).foregroundStyle(.white)
        .padding(.horizontal, 14)
        .frame(maxWidth: .infinity).frame(height: height)
        .glassEffect(.regular.tint(ComposerLook.ink).interactive(), in: .rect(cornerRadius: 14, style: .continuous))
        .overlay { TurningCapsuleBorder(period: reduceMotion ? 0 : 12, cornerRadius: 14) }
    }
}

private struct ComposerButton: View {
    @Binding var talk: ShellView.Talk
    let dictation: Dictation
    let open: (String?) -> Void
    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    @State private var pressed = false
    @State private var holding: Task<Void, Never>?

    var body: some View {
        let listening = talk == .listening
        // A turn every 12 s at rest, every 2.4 s while listening.
        let period = reduceMotion ? 0 : listening ? 2.4 : 12
        ZStack {
            TurningImage(image: ComposerLook.ringImage, period: period)
            Circle().fill(ComposerLook.ink).padding(3)
                .overlay { Circle().strokeBorder(.white.opacity(0.22), lineWidth: 0.5).padding(3) }
            Image(.composerSpark).resizable().frame(width: 24, height: 24).foregroundStyle(.white)
        }
        .frame(width: 62, height: 62)
        .background {
            TurningImage(image: ComposerLook.glowImage, period: period)
                .frame(width: 120, height: 120)
                .scaleEffect(listening ? 1.18 : 1)
                .opacity(listening ? 1 : talk == .away ? 0.3 : 0.45)
                .allowsHitTesting(false)
        }
        .scaleEffect(listening ? 1.12 : pressed ? 0.94 : 1)
        .animation(.spring(duration: 0.35, bounce: 0.35), value: talk)
        .animation(.spring(duration: 0.25), value: pressed)
        .contentShape(.circle)
        .gesture(
            DragGesture(minimumDistance: 0)
                .onChanged { drag in
                    if !pressed {
                        pressed = true
                        holding = Task {
                            try? await Task.sleep(for: .milliseconds(280))
                            guard !Task.isCancelled else { return }
                            talk = .listening
                            await dictation.start()
                            if dictation.state == .unavailable { talk = .idle; pressed = false; open(nil); return }
                            // The first time, iOS asks for permission over the button; a finger lifted meanwhile ends the hold.
                            if !pressed { dictation.cancel(); talk = .idle }
                        }
                    }
                    guard talk != .idle else { return }
                    let away = hypot(drag.translation.width, drag.translation.height) > 36
                    talk = away ? .away : .listening
                }
                .onEnded { _ in
                    holding?.cancel()
                    pressed = false
                    switch talk {
                    case .idle: open(nil)
                    case .away: dictation.cancel(); talk = .idle
                    case .listening:
                        let said = dictation.finish()
                        talk = .idle
                        if !said.isEmpty { open(said) }
                    }
                }
        )
        .sensoryFeedback(.impact(weight: .medium), trigger: talk == .listening)
        .accessibilityElement()
        .accessibilityLabel("Composer")
        .accessibilityHint("Double-tap to open. Hold to say what you need.")
        .accessibilityAddTraits(.isButton)
        .accessibilityAction { open(nil) }
    }
}

/// What you're saying, in a glass bubble over the button, with the voice bars (the canvas's .fab-say).
private struct TalkBubble: View {
    let talk: ShellView.Talk
    let dictation: Dictation

    var body: some View {
        VStack(alignment: .trailing, spacing: 8) {
            if talk == .listening {
                Text("Let go to ask · slide away to cancel")
                    .font(.geist(12.5, .medium)).foregroundStyle(.white)
                    .padding(.horizontal, 10).padding(.vertical, 3)
                    .background(Color(hex: 0x14120E, opacity: 0.55), in: .rect(cornerRadius: 10))
            }
            HStack(spacing: 10) {
                VoiceBars(level: talk == .listening ? dictation.level : 0)
                Text(talk == .away ? "Let go to cancel" : dictation.words.isEmpty ? "Listening…" : dictation.words)
                    .font(.geist(16, .medium)).foregroundStyle(Palette.text)
                    .lineLimit(3)
                    .contentTransition(.opacity)
            }
            .padding(.leading, 14).padding(.trailing, 18).padding(.vertical, 12)
            .frame(minHeight: 48)
            .frame(maxWidth: 320, alignment: .leading)
            .glassEffect(.regular, in: .rect(cornerRadius: 24))
        }
        .animation(.snappy, value: dictation.words)
        .accessibilityElement(children: .combine)
    }
}

/// Four bars, cyan to orange, rising and falling (.fab-bars), taller the louder the voice.
struct VoiceBars: View {
    let level: Double
    @Environment(\.accessibilityReduceMotion) private var reduceMotion

    var body: some View {
        TimelineView(.animation(paused: reduceMotion)) { timeline in
            let t = timeline.date.timeIntervalSinceReferenceDate
            HStack(spacing: 3) {
                ForEach(Array([0, 0.14, 0.28, 0.09].enumerated()), id: \.offset) { _, delay in
                    let wave = (1 - cos(2 * .pi * (t - delay) / 0.8)) / 2
                    Capsule()
                        .fill(LinearGradient(colors: [Palette.brandCyan, Palette.brandOrange], startPoint: .top, endPoint: .bottom))
                        .frame(width: 3.5, height: 20 * (0.3 + 0.7 * wave * (0.45 + 0.55 * level)))
                }
            }
            .frame(height: 22)
        }
        .accessibilityHidden(true)
    }
}

private struct ShellHeader: View {
    let today: TodayModel
    @State private var alertsOpen = false

    var body: some View {
        HStack(spacing: 8) {
            // The brand waves when Today opens; a tap takes Today to its top and waves again.
            Button { today.brandTapped() } label: {
                HStack(spacing: 5) {
                    WavingMark(since: today.waveSince).frame(width: 31, height: 31)
                    Text("Expadu").font(.geist(25, .bold)).tracking(-1.1)
                }
            }
            .buttonStyle(PressStyle())
            .accessibilityLabel("Expadu, back to the top")
            Spacer(minLength: 0)
            Button { alertsOpen = true } label: {
                Image(systemName: "bell.fill").font(.system(size: 18, weight: .medium))
                    .frame(width: 44, height: 44)
                    .overlay(alignment: .topTrailing) {
                        if today.alerts > 0 {
                            Text("\(today.alerts)")
                                .font(.geist(11, .bold)).foregroundStyle(.white)
                                .padding(.horizontal, 5).frame(minWidth: 18, minHeight: 18)
                                .background(Color(hex: 0xD64528), in: .capsule)
                                .overlay { Capsule().strokeBorder(Palette.canvas, lineWidth: 2).padding(-2) }
                                .offset(x: -3, y: 4)
                                .transition(.scale.combined(with: .opacity))
                        }
                    }
            }
            .buttonStyle(IconTileStyle(fill: Palette.surface, size: 44))
            .accessibilityLabel(today.alerts > 0 ? "Alerts, \(today.alerts)" : "Alerts")
            AccountButton()
        }
        .foregroundStyle(Palette.text)
        .padding(.horizontal, 16)
        .padding(.top, 4).padding(.bottom, 10)
        .background {
            // The canvas's .t-topfade: the page slides away under the header. Solid to the header's
            // edge, fading below it, so nothing reads through the brand or the bell.
            Palette.canvas.ignoresSafeArea(edges: .top).allowsHitTesting(false)
        }
        .overlay(alignment: .bottom) {
            LinearGradient(colors: [Palette.canvas, Palette.canvas.opacity(0)], startPoint: .top, endPoint: .bottom)
                .frame(height: 20).offset(y: 20)
                .allowsHitTesting(false)
        }
        .animation(.snappy, value: today.alerts)
        .sheet(isPresented: $alertsOpen) {
            AlertsSheet(page: today.page)
        }
    }
}

/// The account: what Expadu knows about them, and signing out.
struct AccountButton: View {
    @Environment(Session.self) private var session
    @Environment(Pages.self) private var pages

    var body: some View {
        Menu {
            // Breaks after "@" or a dot when it must, never mid-word with a hyphen (QA, 1 Dec 2026: "exam-ple").
            Text(session.email.replacingOccurrences(of: "@", with: "@\u{200B}").replacingOccurrences(of: ".", with: ".\u{200B}"))
            Button("What Expadu knows", systemImage: "person.text.rectangle") { pages.openKnows() }
            Button("Notifications", systemImage: "bell") { pages.openNotifications() }
            Divider()
            Button("Sign out", systemImage: "rectangle.portrait.and.arrow.right", role: .destructive) { Task { await session.signOut() } }
        } label: {
            Text(session.initial)
                .font(.geist(14, .semibold))
                .foregroundStyle(Palette.avatarText)
                .frame(width: 36, height: 36)
                .background(Palette.avatarBackground, in: .circle)
                .frame(width: 44, height: 44)
                .contentShape(.circle)
        }
        .accessibilityLabel("Your account")
    }
}
