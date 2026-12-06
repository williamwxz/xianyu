<template>
  <view>
    <view v-for="item in items" :key="item.id" class="card">
      <view class="name">{{ item.name }}</view>
      <view class="line"><text>菜单价 ¥{{ (item.price_fen / 100).toFixed(2) }}</text>
        <button size="mini" :disabled="busy || !item.available" @click="choose(item)">{{ item.available ? '选餐' : '暂不可选' }}</button>
      </view>
    </view>
    <view v-if="draft" class="overlay">
      <scroll-view scroll-y class="sheet">
        <view class="name">{{ draft.item.name }}</view>
        <picker v-if="children.length" :range="children" range-key="label" @change="chooseChild(Number($event.detail.value))">
          <view class="choice">规格 · {{ variant?.label || '请选择' }} ›</view>
        </picker>
        <view v-for="group in groups" :key="group.condimentLinkId">
          <view class="choice">{{ group.roundNameCn }}（选 {{ group.minItemCount }} 至 {{ group.itemCount }} 份）</view>
          <view v-for="option in group.condimentItemList" :key="option.linkId" class="line">
            <text>{{ option.showNameCn || option.menuCn }}</text>
            <view><button size="mini" @click="change(group,option,-1)">−</button>
              {{ count(group,option) }} <button size="mini" :disabled="Number(option.disabledStatus) === 1" @click="change(group,option,1)">＋</button></view>
          </view>
        </view>
        <view class="line"><button size="mini" @click="draft=null">取消</button><button size="mini" @click="add">加入餐单</button></view>
      </scroll-view>
    </view>
    <view v-if="cart.length" class="card">
      <view class="name">我的餐单 · 到店打包</view>
      <view v-for="(item,i) in cart" :key="item.key" class="line">
        <text>{{ item.label }} × {{ item.goods.quantity }}</text>
        <button size="mini" @click="remove(i)">减一份</button>
      </view>
      <input v-model="phone" type="number" maxlength="11" placeholder="请输入取餐手机号" />
      <button :disabled="busy" @click="checkout">确认餐单，查看应付金额</button>
    </view>
  </view>
</template>
<script setup>
import { computed, ref } from 'vue'
import request from '@/utils/request'
import useMemberStore from '@/stores/member'
import { useLogin } from '@/hooks/useLogin'
const props = defineProps({ source:String, items:Array, city:String, store:String })
const member = useMemberStore()
const busy = ref(false), draft = ref(null), cart = ref([]), phone = ref(member.info?.mobile || '')
const toast = title => uni.showToast({title,icon:'none'})
const children = computed(() => (draft.value?.detail.groupItemList || []).filter(o=>!Number(o.disabledStatus)).map(o=>({...o,label:o.showNameCn || o.nameCn || o.menuCn || o.name || o.linkId})))
const variant = computed(()=>children.value[draft.value?.child])
const roots = computed(()=>variant.value?.condimentRoundList || draft.value?.detail.condimentRoundList || [])
const count = (g,o)=>draft.value?.choices[g.condimentLinkId]?.[o.linkId] || 0
const groups = computed(()=>{
  const result = []
  function visit(rounds) {
    for (const g of rounds) {
      result.push(g)
      for (const o of g.condimentItemList || []) if (count(g,o)) visit(o.modifyRoundList || [])
    }
  }
  visit(roots.value)
  return result
})
function defaults(rounds) {
  for (const g of rounds) {
    const selected = {}
    for (const o of g.condimentItemList || []) {
      if (Number(o.defaultSelected) && !Number(o.disabledStatus)) {
        selected[o.linkId] = Number(o.quantity) || 1
        defaults(o.modifyRoundList || [])
      }
    }
    draft.value.choices[g.condimentLinkId] = selected
  }
}
function chooseChild(i) {
  draft.value.child=i
  draft.value.choices={}
  defaults(roots.value)
}
function change(g,o,delta) {
  const current = draft.value.choices[g.condimentLinkId] ||= {}
  const total = Object.values(current).reduce((s,n)=>s+n,0)
  if (delta>0 && total>=Number(g.itemCount)) {
    if (Number(g.itemCount)!==1) return toast('已达本组份数上限')
    for (const id of Object.keys(current)) delete current[id]
  }
  if (delta>0 && !count(g,o)) defaults(o.modifyRoundList || [])
  current[o.linkId] = Math.max(0,count(g,o)+delta)
}
async function choose(item) {
  if (!member.token) return useLogin().setLoginBack({url:'/addon/baijia_tools/pages/dining/menu',param:{brand:'kfc',source:props.source,city:props.city,store:props.store}})
  busy.value=true
  try {
    const {data} = await request.get('baijia_tools/native/kfc-item',{store:props.store,source:props.source,item:item.id})
    if (!data || String(data.linkId)!==item.id) return toast('餐品已更新，请刷新')
    draft.value={item,detail:data,choices:{},child:0}
    chooseChild(0)
  } finally { busy.value=false }
}
function add() {
  const {item,detail} = draft.value
  const goods = {linkId:item.id,quantity:1,condimentItems:[]}
  const labels=[item.name]
  if (String(detail.menuFlag)==='3' && !variant.value) return toast('暂无可选规格')
  if (variant.value) { goods.childLinkId=String(variant.value.linkId); labels.push(variant.value.label) }
  for (const g of groups.value) {
    let total=0
    for (const o of g.condimentItemList || []) {
      const n=count(g,o)
      if (!n) continue
      total+=n
      goods.condimentItems.push({condimentLinkId:String(g.condimentLinkId),linkId:String(o.linkId),quantity:n})
      labels.push((o.showNameCn || o.menuCn)+'×'+n)
    }
    if (total<Number(g.minItemCount) || total>Number(g.itemCount)) return toast('请核对'+g.roundNameCn)
  }
  const key=JSON.stringify(goods)
  const existing=cart.value.find(i=>i.key===key)
  if (existing && existing.goods.quantity<99) existing.goods.quantity++
  else if (!existing && cart.value.length<20) cart.value.push({key,goods,label:labels.join(' · ')})
  else return toast('餐品数量已达上限')
  draft.value=null
}
function remove(i) {
  if (--cart.value[i].goods.quantity===0) cart.value.splice(i,1)
}
let last='', requestKey=''
async function checkout() {
  if (busy.value) return
  if (!/^1\d{10}$/.test(phone.value)) return toast('请输入有效手机号')
  const args={source:props.source,city:props.city,store:props.store,phone:phone.value,goods:cart.value.map(i=>i.goods)}
  const payload=JSON.stringify(args)
  if (last!==payload) {
    last=payload
    requestKey=Date.now().toString(36)+'-'+Math.random().toString(36).slice(2)+'-'+Math.random().toString(36).slice(2)
  }
  busy.value=true
  try {
    const {data}=await request.post('baijia_tools/kfc/checkout',{...args,request_key:requestKey})
    // Keep the key only to retry a request that got no answer; the next confirm must re-quote.
    last=''
    if (data.state==='expired') return toast('报价已过期，请重新确认')
    uni.navigateTo({url:'./order?sn='+encodeURIComponent(data.id)})
  } finally {busy.value=false}
}
</script>
<style scoped>
@import "../pages/dining/style.css";
.line { display:flex; align-items:center; justify-content:space-between; gap:16rpx; padding:12rpx 0 }
.line button { margin:0; flex-shrink:0 }
.overlay { position:fixed; inset:0; z-index:5; display:flex; align-items:flex-end; background:#0006 }
.sheet { max-height:75vh; background:white; border-radius:24rpx 24rpx 0 0; padding:32rpx; box-sizing:border-box; padding-bottom:calc(32rpx + env(safe-area-inset-bottom)) }
.choice,input { margin:20rpx 0 }
</style>
