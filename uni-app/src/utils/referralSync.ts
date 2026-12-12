import { getToken } from '@/utils/common'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { extractInviteMid, normalizeMemberId } from '@/addon/baijia_tools/lib/referral.mjs'

let inflightBind: Promise<void> | null = null

export function resolveCurrentMemberId(): string {
    try {
        const storeId = normalizeMemberId(useMemberStore().info?.member_id)
        if (storeId) return storeId
    } catch {}
    try {
        const storedId = normalizeMemberId(uni.getStorageSync('wap_member_id'))
        if (storedId) return storedId
        const infoId = normalizeMemberId(uni.getStorageSync('wap_member_info')?.member_id)
        if (infoId) return infoId
    } catch {}
    return ''
}

export function saveInviteReferrer(input: unknown): string {
    const mid = extractInviteMid(input)
    if (!mid) return ''
    const selfId = resolveCurrentMemberId()
    if (selfId && selfId === mid) return ''
    try {
        uni.setStorageSync('pid', mid)
    } catch {}
    if (getToken()) {
        syncPendingReferrer()
    }
    return mid
}

export function syncPendingReferrer(): Promise<void> {
    if (inflightBind) return inflightBind
    const token = getToken()
    if (!token) return Promise.resolve()

    const pid = extractInviteMid(uni.getStorageSync('pid'))
    if (!pid) return Promise.resolve()

    const memberStore = useMemberStore()
    const info: any = memberStore.info
    const selfId = resolveCurrentMemberId()
    if (selfId && selfId === pid) {
        try { uni.removeStorageSync('pid') } catch {}
        return Promise.resolve()
    }
    if (info && Number(info.pid || 0) > 0) {
        try { uni.removeStorageSync('pid') } catch {}
        return Promise.resolve()
    }

    inflightBind = request
        .post('baijia_tools/distribution/bind-referrer', { pid: Number(pid) }, { showErrorMessage: false })
        .then((res: any) => {
            const data = res?.data || {}
            const reason = String(data.reason || '')
            if (data.bound || ['already_bound', 'self', 'cycle', 'inviter_not_found'].includes(reason)) {
                try { uni.removeStorageSync('pid') } catch {}
            }
            if (data.bound) {
                if (memberStore.info) {
                    memberStore.info = { ...memberStore.info, pid: Number(data.pid || pid) }
                }
                memberStore.getMemberInfo()
            }
        })
        .catch(() => {})
        .finally(() => {
            inflightBind = null
        })

    return inflightBind
}
