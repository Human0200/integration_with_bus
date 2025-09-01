export interface LogEntry {
    time: string
    date: string
    newStatus: string
    oldStatus?: string
    entity: string
    user: string
    from: string
    interval: number
}

export interface LogState {
    entries: LogEntry[]
    storageSettings: {
        days: 3 | 5 | 7
    }
    totalChanges: number
}
