import CoreLocation
import Foundation

/// Where the person is, asked once; nil when the answer is no or doesn't come.
///
/// Among tall buildings or underground the phone's first fix can be hundreds of metres off, and a
/// board built from it shows a stop the person isn't at. So it listens for a few seconds and keeps
/// the most precise fix; one that stays rough comes back with its accuracy, for the caller to weigh.
@MainActor
final class OneLocation: NSObject, CLLocationManagerDelegate {
    /// Travel's board when the phone won't say where it is. Today never guesses: a leave time from a guessed place would be wrong.
    nonisolated static let neumarkt = CLLocationCoordinate2D(latitude: 50.9356, longitude: 6.9480)
    /// A fix this precise is taken at once.
    static let good: CLLocationAccuracy = 35
    /// Coarser than this, a fix isn't trusted to pick a stop.
    static let rough: CLLocationAccuracy = 120

    private let manager = CLLocationManager()
    /// Everyone asking while the phone listens: each gets the same answer.
    private var waiting: [CheckedContinuation<CLLocation?, Never>] = []
    private var best: CLLocation?
    /// The permission as iOS last told the delegate; never read on the spot, which waits on iOS's location
    /// service: a slow one held Today on a blank screen at launch (5 Dec 2026).
    private var status: CLAuthorizationStatus?
    private var awaitingStatus: [CheckedContinuation<Void, Never>] = []
    /// The last precise fix this session, for a second ask within half a minute.
    private var lastGood: CLLocation?

    /// The accuracy of the last fix handed out, in metres (nil before any).
    private(set) var lastAccuracy: CLLocationAccuracy?

    override init() {
        super.init()
        manager.delegate = self
        manager.desiredAccuracy = kCLLocationAccuracyBest
        manager.distanceFilter = kCLDistanceFilterNone
    }

    func coordinate() async -> CLLocationCoordinate2D? {
        await fix()?.coordinate
    }

    /// The most precise fix within a few seconds, with its accuracy.
    func fix() async -> CLLocation? {
        if status == nil { await statusKnown() }
        switch status {
        case .denied?, .restricted?: return nil
        case .notDetermined?: manager.requestWhenInUseAuthorization()
        default: break
        }
        if let recent = lastGood, recent.timestamp.timeIntervalSinceNow > -30, recent.horizontalAccuracy >= 0, recent.horizontalAccuracy <= Self.good {
            lastAccuracy = recent.horizontalAccuracy
            return recent
        }
        let location = await withCheckedContinuation { continuation in
            // Already listening: wait for the same answer (a second caller used to cut the first short
            // with no fix at all).
            waiting.append(continuation)
            guard waiting.count == 1 else { return }
            best = nil
            manager.startUpdatingLocation()
            let round = rounds &+ 1
            rounds = round
            Task { [weak self] in
                try? await Task.sleep(for: .seconds(5))
                // Only this round's: an earlier round's timer never answers a later one early.
                if self?.rounds == round { self?.answer() }
            }
        }
        lastAccuracy = location?.horizontalAccuracy
        return location
    }

    private func answer() {
        guard !waiting.isEmpty else { return }
        manager.stopUpdatingLocation()
        let found = best
        let all = waiting
        waiting = []
        best = nil
        rounds &+= 1
        for continuation in all { continuation.resume(returning: found) }
    }

    /// Which listening round the timer belongs to.
    private var rounds = 0

    /// Until iOS has said what the permission is (it does right after the delegate is set), for two seconds at most.
    private func statusKnown() async {
        await withCheckedContinuation { continuation in
            awaitingStatus.append(continuation)
            guard awaitingStatus.count == 1 else { return }
            Task { [weak self] in
                try? await Task.sleep(for: .seconds(2))
                self?.statusArrived()
            }
        }
    }

    private func statusArrived() {
        let all = awaitingStatus
        awaitingStatus = []
        for continuation in all { continuation.resume() }
    }

    private func take(_ location: CLLocation) {
        guard location.horizontalAccuracy >= 0, location.timestamp.timeIntervalSinceNow > -30 else { return }
        if best == nil || location.horizontalAccuracy < best!.horizontalAccuracy { best = location }
        if location.horizontalAccuracy <= Self.good { lastGood = location; answer() }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) {
        Task { @MainActor in
            for location in locations { self.take(location) }
        }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didFailWithError error: any Error) {
        Task { @MainActor in self.answer() }
    }

    nonisolated func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        let status = manager.authorizationStatus
        Task { @MainActor in
            self.status = status
            self.statusArrived()
            if status == .denied || status == .restricted { self.answer() }
        }
    }
}
